<?php

namespace App\Domains\Tenancy\Http;

use App\Domains\Platform\Support\Quota;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Support\TenantRule;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AgencyController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Agency::class);

        return Inertia::render('company/agencies', ['agencies' => Agency::orderBy('name')->get()]);
    }

    public function store(Request $request, Quota $quota): RedirectResponse
    {
        Gate::authorize('create', Agency::class);

        $data = $this->validated($request, null);

        DB::transaction(function () use ($data, $quota): void {
            if ($data['is_active'] ?? true) {
                $quota->ensureRoomForAgency();
            }

            Agency::create($data);
        });

        return back();
    }

    public function update(Request $request, Agency $agency, Quota $quota): RedirectResponse
    {
        Gate::authorize('update', $agency);

        $data = $this->validated($request, $agency->id);

        DB::transaction(function () use ($agency, $data, $quota): void {
            if (($data['is_active'] ?? false) && ! $agency->getAttribute('is_active')) {
                $quota->ensureRoomForAgency();
            }

            // Verrou sur les agences de l'entreprise : deux désactivations simultanées restent contrôlées.
            $active = Agency::where('is_active', true)->lockForUpdate()->pluck('id');

            if (($data['is_active'] ?? true) == false && $active->all() === [$agency->id]) {
                throw ValidationException::withMessages(['is_active' => "L'entreprise doit garder une agence active."]);
            }

            $agency->update($data);
        });

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?string $ignore): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'alpha_dash:ascii', 'max:20', TenantRule::unique('agencies', 'code')->ignore($ignore)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
