<?php

namespace App\Domains\Reporting\Http;

use App\Domains\Billing\Models\Payment;
use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Stock\Http\StockAccess;
use App\Domains\Stock\Models\StockLevel;
use App\Domains\Stock\Models\StockReservation;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Vue du jour : chacun ne voit que les dossiers, montants et stocks auxquels il a droit. */
class DashboardController extends Controller
{
    private const DONE = [TicketStatus::Delivered, TicketStatus::Closed, TicketStatus::Cancelled];

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        // Le superadministrateur n'a pas d'atelier : sa place est sur la console.
        if ($user->tenant_id === null && $user->is_super_admin) {
            return to_route('platform');
        }

        if ($user->tenant_id === null) {
            return Inertia::render('dashboard', ['board' => null]);
        }

        $timezone = (string) Tenant::whereKey($user->tenant_id)->value('timezone');
        $today = now($timezone)->startOfDay();
        $visible = fn (): Builder => Ticket::visibleTo($user);
        $open = fn (): Builder => $visible()->whereNotIn('status', array_map(fn (TicketStatus $s) => $s->value, self::DONE));
        $row = fn (Ticket $t) => $t->only(['id', 'reference', 'contact_name', 'status']);

        return Inertia::render('dashboard', ['board' => [
            'open' => $open()->count(),
            'overdue' => $visible()->overdue()->count(),
            // Demandes reçues sur les sept derniers jours, jour par jour.
            'received' => collect(range(6, 0))->map(fn (int $ago) => [
                'date' => $today->copy()->subDays($ago)->toDateString(),
                'count' => $visible()->whereBetween('created_at', [$today->copy()->subDays($ago)->utc(), $today->copy()->subDays($ago)->endOfDay()->utc()])->count(),
            ]),
            'statuses' => $open()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'late' => $visible()->overdue()->orderBy('due_at')->limit(5)->get()->map($row),
            'ready' => $visible()->where('status', TicketStatus::Ready->value)->latest('id')->limit(5)->get()->map($row),
            'appointments' => $visible()->whereBetween('appointment_at', [$today->copy()->utc(), $today->copy()->endOfDay()->utc()])
                ->with('technician:id,name')->orderBy('appointment_at')->limit(10)->get()
                ->map(fn (Ticket $t) => [...$row($t), 'at' => $t->appointment_at?->setTimezone($timezone)->format('H:i'), 'technician' => $t->technician?->getAttribute('name')]),
            'money' => $user->can(Permission::RecordPayments->value) ? $this->money($user, $today->copy()) : null,
            'lowStock' => $user->can(Permission::ManageStock->value) ? $this->lowStock($user) : null,
        ]]);
    }

    /** @return array{today: mixed, week: mixed} */
    private function money(User $user, CarbonInterface $today): array
    {
        // Hors administrateur : seulement les encaissements des dossiers visibles.
        $payments = fn () => Payment::when(! $user->hasRole('admin'), fn ($q) => $q->whereIn('ticket_id', Ticket::visibleTo($user)->select('id')));
        $between = fn (int $ago) => [$today->copy()->subDays($ago)->utc(), $today->copy()->subDays($ago)->endOfDay()->utc()];

        return [
            'today' => $payments()->whereBetween('created_at', $between(0))->toBase()->selectRaw('method, sum(amount) as total')->groupBy('method')->pluck('total', 'method'),
            'week' => collect(range(6, 0))->map(fn (int $ago) => [
                'date' => $today->copy()->subDays($ago)->toDateString(),
                'total' => (int) $payments()->whereBetween('created_at', $between($ago))->sum('amount'),
            ]),
        ];
    }

    /** @return list<array{name: string, available: float, minimum: float}> */
    private function lowStock(User $user): array
    {
        $locations = StockAccess::locations($user)->pluck('id');
        $levels = StockLevel::whereIn('location_id', $locations)->get()->groupBy('catalog_item_id');
        $reserved = StockReservation::whereIn('location_id', $locations)->get()->groupBy('catalog_item_id');

        return CatalogItem::where('stock_tracked', true)->where('min_stock_milli', '>', 0)->get()
            ->map(fn (CatalogItem $item) => [
                'name' => (string) $item->getAttribute('name'),
                'available' => (float) (((int) $levels->get($item->id)?->sum('quantity_milli') - (int) $reserved->get($item->id)?->sum('quantity_milli')) / 1000),
                'minimum' => (float) ((int) $item->getAttribute('min_stock_milli') / 1000),
            ])
            ->filter(fn (array $line) => $line['available'] <= $line['minimum'])->take(5)->pipe(fn ($lines) => array_values($lines->all()));
    }
}
