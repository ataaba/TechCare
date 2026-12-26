<?php

namespace App\Domains\Stock\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Stock\Models\Supplier;
use App\Domains\Tenancy\Support\TenantRule;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(Permission::ManageStock->value);

        return Inertia::render('stock/suppliers', ['suppliers' => Supplier::orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new Supplier);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        return $this->save($request, $supplier);
    }

    private function save(Request $request, Supplier $supplier): RedirectResponse
    {
        Gate::authorize(Permission::ManageStock->value);

        $supplier->fill($request->validate([
            'name' => ['required', 'string', 'max:120', TenantRule::unique('suppliers', 'name')->ignore($supplier->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]))->save();

        return back();
    }
}
