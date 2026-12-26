<?php

namespace App\Domains\Stock\Http;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Stock\Actions\StockLedger;
use App\Domains\Stock\Models\StockLevel;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockReservation;
use App\Domains\Stock\Models\StockUnit;
use App\Domains\Stock\Models\Supplier;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockController extends Controller
{
    public function __construct(private StockLedger $ledger) {}

    public function index(Request $request): Response
    {
        abort_unless(StockAccess::canSee($request->user()), 403);
        $locations = StockAccess::locations($request->user())->orderBy('name')->get();
        $ids = $locations->pluck('id');

        $levels = StockLevel::whereIn('location_id', $ids)->get();
        $reserved = StockReservation::whereIn('location_id', $ids)->where('quantity_milli', '>', 0)->get()
            ->groupBy(fn (StockReservation $r) => "{$r->location_id}|{$r->catalog_item_id}")
            ->map(fn ($group) => (int) $group->sum('quantity_milli'));
        $items = CatalogItem::where('stock_tracked', true)->orderBy('name')->get();

        $rows = $levels->map(fn (StockLevel $level) => [
            'location_id' => $level->getAttribute('location_id'),
            'catalog_item_id' => $level->getAttribute('catalog_item_id'),
            'quantity_milli' => $level->quantity_milli,
            'reserved_milli' => $held = $reserved->get($level->getAttribute('location_id').'|'.$level->getAttribute('catalog_item_id'), 0),
            'available_milli' => $level->quantity_milli - $held,
        ]);
        $available = $rows->groupBy('catalog_item_id')->map(fn ($group) => (int) $group->sum('available_milli'));

        return Inertia::render('stock/index', [
            'locations' => $locations,
            'agencies' => Agency::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'items' => $items->map->only(['id', 'name', 'reference', 'serialized', 'min_stock_milli']),
            'levels' => $rows->values(),
            // Seuil atteint : à recommander.
            'alerts' => $items->filter(fn (CatalogItem $i) => $i->getAttribute('min_stock_milli') > 0
                && $available->get($i->id, 0) <= $i->getAttribute('min_stock_milli'))->pluck('id')->values(),
            'units' => StockUnit::whereIn('location_id', $ids)->where('in_stock', true)->orderBy('serial')->get(['catalog_item_id', 'location_id', 'serial']),
            'movements' => StockMovement::whereIn('location_id', $ids)->latest('id')->limit(100)->get()
                // Les prix d'achat restent réservés à la gestion du stock.
                ->when(! $request->user()->can(Permission::ManageStock->value), fn ($list) => $list->makeHidden('unit_cost')),
        ]);
    }

    public function entry(Request $request): RedirectResponse
    {
        $data = $this->operation($request, [
            'supplier_id' => ['nullable', TenantRule::exists('suppliers')->where('is_active', true)],
            'unit_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'serial' => ['nullable', 'string', 'max:80'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $item = $this->item($data['catalog_item_id']);

        DB::transaction(function () use ($request, $data, $item): void {
            $cost = isset($data['unit_cost']) ? (int) $data['unit_cost'] : null;
            $this->ledger->move(StockAccess::location($request->user(), $data['location_id']), $item, (int) $data['quantity_milli'], 'entry', $request->user(), [
                'supplier_id' => $data['supplier_id'] ?? null, 'unit_cost' => $cost,
                'serial' => $data['serial'] ?? null, 'reason' => $data['reason'] ?? null,
            ]);

            // Dernier prix d'achat connu.
            if ($cost !== null) {
                $item->update(['purchase_price' => $cost]);
            }
        });

        return back();
    }

    /** Sortie hors intervention (casse, perte, retour fournisseur) : motif obligatoire. */
    public function exit(Request $request): RedirectResponse
    {
        $data = $this->operation($request, ['reason' => ['required', 'string', 'max:500'], 'serial' => ['nullable', 'string', 'max:80']]);

        $this->ledger->move(StockAccess::location($request->user(), $data['location_id']), $this->item($data['catalog_item_id']),
            -(int) $data['quantity_milli'], 'exit', $request->user(), ['serial' => $data['serial'] ?? null, 'reason' => $data['reason']]);

        return back();
    }

    public function count(Request $request): RedirectResponse
    {
        Gate::authorize(Permission::ManageStock->value);
        $data = $request->validate([
            'location_id' => ['required', TenantRule::exists('stock_locations')],
            'catalog_item_id' => ['required', TenantRule::exists('catalog_items')],
            'counted_milli' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->ledger->count(StockAccess::location($request->user(), $data['location_id']), $this->item($data['catalog_item_id']),
            (int) $data['counted_milli'], $data['reason'], $request->user());

        return back();
    }

    public function transfer(Request $request): RedirectResponse
    {
        $data = $this->operation($request, [
            'to_location_id' => ['required', 'different:location_id', TenantRule::exists('stock_locations')],
            'serial' => ['nullable', 'string', 'max:80'],
        ]);
        // La destination peut être une autre agence : seul le départ est limité aux siennes.
        $this->ledger->transfer(
            StockAccess::location($request->user(), $data['location_id']),
            StockLocation::whereKey($data['to_location_id'])->where('is_active', true)->firstOrFail(),
            $this->item($data['catalog_item_id']), (int) $data['quantity_milli'], $request->user(), $data['serial'] ?? null,
        );

        return back();
    }

    public function reserve(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless(StockAccess::canSee($request->user()), 403);
        $data = $request->validate([
            'location_id' => ['required', TenantRule::exists('stock_locations')],
            'catalog_item_id' => ['required', TenantRule::exists('catalog_items')],
            'quantity_milli' => ['required', 'integer', 'min:1', 'max:1000000000'],
        ]);

        $this->ledger->reserve($ticket, StockAccess::location($request->user(), $data['location_id']),
            $this->item($data['catalog_item_id']), (int) $data['quantity_milli'], $request->user());

        return back();
    }

    public function unreserve(Request $request, StockReservation $reservation): RedirectResponse
    {
        Gate::authorize('view', Ticket::whereKey($reservation->ticket_id)->firstOrFail());
        abort_unless(StockAccess::canSee($request->user()), 403);
        $reservation->update(['quantity_milli' => 0]);

        return back();
    }

    /**
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function operation(Request $request, array $rules): array
    {
        Gate::authorize(Permission::ManageStock->value);

        return $request->validate([
            'location_id' => ['required', TenantRule::exists('stock_locations')],
            'catalog_item_id' => ['required', TenantRule::exists('catalog_items')],
            'quantity_milli' => ['required', 'integer', 'min:1', 'max:1000000000'],
            ...$rules,
        ]);
    }

    private function item(string $id): CatalogItem
    {
        return CatalogItem::whereKey($id)->firstOrFail();
    }
}
