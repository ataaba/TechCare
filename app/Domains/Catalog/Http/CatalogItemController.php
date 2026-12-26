<?php

namespace App\Domains\Catalog\Http;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Tenancy\Support\TenantRule;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogItemController extends Controller
{
    public function index(Request $request): Response
    {
        $search = (string) $request->string('search');

        $seesCosts = $request->user()->can(Permission::ManageStock->value);

        return Inertia::render('catalog/items', [
            'items' => CatalogItem::query()
                ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->whereLike('name', "%{$search}%")->orWhereLike('reference', "%{$search}%")))
                ->orderBy('name')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (CatalogItem $item) => $seesCosts ? $item : $item->makeHidden('purchase_price')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new CatalogItem);
    }

    public function update(Request $request, CatalogItem $item): RedirectResponse
    {
        return $this->save($request, $item);
    }

    private function save(Request $request, CatalogItem $item): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);

        $data = $request->validate([
            'type' => ['required', 'in:service,part'],
            'name' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:60', TenantRule::unique('catalog_items', 'reference')->ignore($item->id)],
            'unit_price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'category_id' => ['nullable', TenantRule::exists('service_categories')->where('is_active', true)],
            'tax_id' => ['nullable', TenantRule::exists('taxes')->where('is_active', true)],
            'is_active' => ['required', 'boolean'],
            'stock_tracked' => ['sometimes', 'boolean'],
            'serialized' => ['sometimes', 'boolean'],
            'purchase_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:1000000000'],
            'min_stock_milli' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'supplier_id' => ['sometimes', 'nullable', TenantRule::exists('suppliers')],
            'warranty_days' => ['sometimes', 'nullable', 'integer', 'between:0,3650'],
        ]);
        $item->fill($data);

        // Changer le mode de suivi après des mouvements rendrait les quantités fausses.
        if ($item->exists && $item->isDirty(['stock_tracked', 'serialized'])
            && StockMovement::where('catalog_item_id', $item->id)->exists()) {
            throw ValidationException::withMessages(['serialized' => 'Cet article a déjà des mouvements de stock.']);
        }

        $item->save();

        return back();
    }
}
