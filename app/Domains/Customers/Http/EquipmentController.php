<?php

namespace App\Domains\Customers\Http;

use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Models\Equipment;
use App\Domains\Identity\Enums\Permission;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Pas de suppression : les dossiers gardent l'historique de l'appareil. */
class EquipmentController extends Controller
{
    public function store(Request $request, Customer $customer): RedirectResponse
    {
        Gate::authorize(Permission::CreateCustomers->value);
        $customer->equipments()->create($this->validated($request));

        return back();
    }

    public function update(Request $request, Customer $customer, Equipment $equipment): RedirectResponse
    {
        Gate::authorize(Permission::CreateCustomers->value);
        abort_unless($equipment->getAttribute('customer_id') === $customer->id, 404);
        $equipment->update($this->validated($request));

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'brand' => ['nullable', 'required_without_all:model,serial_number', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'serial_number' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
