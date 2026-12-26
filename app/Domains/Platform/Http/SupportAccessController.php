<?php

namespace App\Domains\Platform\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Platform\Models\SupportGrant;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** SAA-05 : l'entreprise ouvre elle-même l'accès au support, pour un temps limité. */
class SupportAccessController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(Permission::ManageSettings->value);

        return Inertia::render('company/support-access', ['grants' => SupportGrant::latest('id')->limit(50)->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'hours' => ['required', 'integer', 'between:1,72']]);

        SupportGrant::create([
            'granted_by_id' => $request->user()->id, 'reason' => $data['reason'], 'expires_at' => now()->addHours((int) $data['hours']),
        ]);

        return back();
    }

    public function destroy(SupportGrant $grant): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);
        $grant->update(['revoked_at' => now()]);

        return back();
    }
}
