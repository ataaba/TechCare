<?php

namespace App\Domains\Catalog\Http;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Tenancy\Support\TenantRule;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TaxController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('catalog/taxes', ['taxes' => Tax::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Tax);
    }

    public function update(Request $request, Tax $tax): RedirectResponse
    {
        return $this->save($request, $tax);
    }

    private function save(Request $request, Tax $tax): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', TenantRule::unique('taxes', 'name')->ignore($tax->id)],
            'rate_bps' => ['required', 'integer', 'between:0,10000'],
            'is_default' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);

        if ($data['is_default'] && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'La taxe par défaut doit rester active.']);
        }

        if ($tax->exists && ! $data['is_active'] && CatalogItem::where('tax_id', $tax->id)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['is_active' => 'Des articles actifs utilisent cette taxe.']);
        }

        DB::transaction(function () use ($data, $tax): void {
            // Une seule taxe par défaut par entreprise.
            if ($data['is_default']) {
                Tax::whereKeyNot($tax->id ?? '')->update(['is_default' => false]);
            }

            $tax->fill($data)->save();
        });

        return back();
    }
}
