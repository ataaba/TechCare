<?php

namespace App\Domains\Stock\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Tenancy\Support\TenantRule;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LocationController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new StockLocation);
    }

    public function update(Request $request, StockLocation $location): RedirectResponse
    {
        return $this->save($request, $location);
    }

    private function save(Request $request, StockLocation $location): RedirectResponse
    {
        // Créer un emplacement relève des réglages de l'entreprise.
        Gate::authorize(Permission::ManageSettings->value);

        $data = $request->validate([
            // Un emplacement ne change pas d'agence : son historique y resterait attaché.
            'agency_id' => $location->exists ? ['prohibited'] : ['required', TenantRule::exists('agencies')->where('is_active', true)],
            'name' => ['required', 'string', 'max:80', TenantRule::unique('stock_locations', 'name')
                ->where('agency_id', $location->exists ? $location->agency_id : $request->input('agency_id'))->ignore($location->id)],
            'is_active' => ['required', 'boolean'],
        ]);
        $location->fill($data)->save();

        return back();
    }
}
