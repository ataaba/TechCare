<?php

namespace App\Domains\Tenancy\Http;

use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Tenancy\Actions\UpdateCompany;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Domains\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** SAA-02. L'entreprise modifiée est toujours celle de l'utilisateur connecté. */
class CompanySettingsController extends Controller
{
    public function __construct(private TenantContext $context) {}

    public function edit(): Response
    {
        Gate::authorize(Permission::ManageSettings->value);
        $tenant = $this->tenant();

        return Inertia::render('company/settings', [
            'company' => $tenant->makeHidden('logo_path'),
            'logoUrl' => $tenant->logo_path ? route('company.logo') : null,
            'defaultPrefixes' => NumberGenerator::PREFIXES,
            'categories' => ServiceCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Avec un fichier, le navigateur envoie un POST avec _method=PUT. */
    public function update(UpdateCompanyRequest $request, UpdateCompany $update): RedirectResponse
    {
        $tenant = $this->tenant();
        $data = collect($request->validated())->except('logo')->all();
        $previous = $tenant->logo_path;

        if ($request->hasFile('logo')) {
            $data['logo_path'] = $request->file('logo')->store("tenants/{$tenant->id}/branding", 'local');
        }

        try {
            $update->handle($tenant, $data);
        } catch (Throwable $e) {
            if (isset($data['logo_path'])) {
                Storage::disk('local')->delete($data['logo_path']);
            }

            throw $e;
        }

        // L'ancien fichier n'est supprimé qu'une fois le nouveau enregistré.
        if ($previous !== null && isset($data['logo_path'])) {
            Storage::disk('local')->delete($previous);
        }

        return back();
    }

    public function logo(): StreamedResponse
    {
        $path = $this->tenant()->logo_path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, headers: ['X-Content-Type-Options' => 'nosniff']);
    }

    private function tenant(): Tenant
    {
        return Tenant::findOrFail($this->context->requireId());
    }
}
