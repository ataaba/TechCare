<?php

namespace App\Domains\Platform\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Media\Models\Media;
use App\Domains\Platform\Models\Plan;
use App\Domains\Platform\Models\SaasInvoice;
use App\Domains\Platform\Support\Quota;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Ce que l'administrateur d'une entreprise voit de son abonnement. */
class SubscriptionController extends Controller
{
    public function show(Request $request, Quota $quota): Response
    {
        Gate::authorize(Permission::ManageSettings->value);
        $tenant = Tenant::whereKey($request->user()->tenant_id)->firstOrFail();

        return Inertia::render('company/subscription', [
            'plan' => $quota->plan(),
            'subscription' => $tenant->only(['trial_ends_at', 'paid_until', 'suspended_at', 'suspension_reason']),
            'usage' => $this->usage(),
            'plans' => Plan::where('is_active', true)->orderBy('monthly_price')->get(),
            'invoices' => SaasInvoice::where('tenant_id', $tenant->id)->orderByDesc('period_start')->get(),
        ]);
    }

    /** Changement de formule : seulement si l'usage actuel tient dans la nouvelle. */
    public function change(Request $request): RedirectResponse
    {
        Gate::authorize(Permission::ManageSettings->value);
        $code = $request->validate(['plan' => ['required', Rule::exists('plans', 'code')->where('is_active', true)]])['plan'];
        $tenant = Tenant::whereKey($request->user()->tenant_id)->firstOrFail();
        // Une entreprise sans abonnement ne s'en crée pas un elle-même.
        abort_if($tenant->getAttribute('plan_id') === null, 409);
        $plan = Plan::where('code', $code)->firstOrFail();
        $usage = $this->usage();

        if ($usage['users'] > $plan->max_users || $usage['agencies'] > $plan->max_agencies
            || ($plan->max_storage_mb !== null && $usage['storage_mb'] > $plan->max_storage_mb)) {
            throw ValidationException::withMessages(['plan' => 'Votre usage actuel dépasse cette offre.']);
        }

        $tenant->forceFill(['plan_id' => $plan->id])->save();
        activity()->withProperties(['plan' => $plan->code])->log('plan_changed');

        return back();
    }

    /** @return array{users: int, agencies: int, storage_mb: int} */
    private function usage(): array
    {
        return [
            'users' => User::forCurrentTenant()->where('is_active', true)->count(),
            'agencies' => Agency::where('is_active', true)->count(),
            'storage_mb' => (int) ceil((int) Media::where('status', '!=', 'rejected')->sum('size') / 1048576),
        ];
    }
}
