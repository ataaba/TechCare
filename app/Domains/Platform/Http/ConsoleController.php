<?php

namespace App\Domains\Platform\Http;

use App\Domains\Media\Models\Media;
use App\Domains\Platform\Actions\RunSubscription;
use App\Domains\Platform\Models\Plan;
use App\Domains\Platform\Models\SaasInvoice;
use App\Domains\Tenancy\Actions\CreateTenant;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Console de la plateforme : des volumes et des montants, jamais le contenu des dossiers. */
class ConsoleController extends Controller
{
    public function __construct(private TenantContext $context) {}

    public function index(): Response
    {
        $today = now()->toDateString();
        $tenants = Tenant::all();
        $prices = Plan::pluck('monthly_price', 'id');
        $paying = $tenants->filter(fn (Tenant $t) => $t->is_active && $t->getAttribute('suspended_at') === null
            && $t->getAttribute('paid_until') !== null && (string) $t->getAttribute('paid_until') >= $today);
        $since = now()->subDays(30);
        $lost = $tenants->filter(fn (Tenant $t) => ($at = $t->getAttribute('suspended_at')) && $at >= $since)->count();

        return Inertia::render('platform/dashboard', [
            'metrics' => [
                'tenants' => $tenants->count(),
                'active_subscriptions' => $paying->count(),
                'mrr' => (int) $paying->sum(fn (Tenant $t) => $prices[$t->getAttribute('plan_id')] ?? 0),
                'unpaid' => (int) SaasInvoice::where('status', 'due')->where('period_start', '<=', $today)->sum('amount'),
                // Part des entreprises suspendues ces 30 derniers jours.
                'churn' => $tenants->count() > 0 ? round($lost / $tenants->count(), 3) : null,
            ],
            'tenants' => $tenants->sortBy('name')->values()->map(fn (Tenant $t) => [
                ...$t->only(['id', 'name', 'slug', 'is_active', 'plan_id', 'trial_ends_at', 'paid_until', 'suspended_at', 'suspension_reason']),
                ...$this->context->run($t->id, fn () => [
                    'users' => User::forCurrentTenant()->where('is_active', true)->count(),
                    'agencies' => Agency::where('is_active', true)->count(),
                    'tickets_30_days' => Ticket::where('created_at', '>=', now()->subDays(30))->count(),
                    'storage_mb' => (int) ceil((int) Media::where('status', '!=', 'rejected')->sum('size') / 1048576),
                ]),
            ]),
            'plans' => Plan::orderBy('monthly_price')->get(),
            'invoices' => SaasInvoice::where('status', 'due')->orderBy('period_start')->limit(200)->get(),
        ]);
    }

    public function store(Request $request, CreateTenant $create): RedirectResponse
    {
        $request->merge(['admin_email' => mb_strtolower((string) $request->input('admin_email'))]);
        $data = $request->validate([...CreateTenant::rules(), 'plan_id' => ['nullable', Rule::exists('plans', 'id')]]);
        $create->handle($data['name'], $data['slug'], $data['admin_name'], $data['admin_email'], ['plan_id' => $data['plan_id'] ?? null]);

        return back();
    }

    public function update(Request $request, Tenant $company): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['present', 'nullable', Rule::exists('plans', 'id')],
            'is_active' => ['required', 'boolean'],
            'suspended' => ['required', 'boolean'],
            'suspension_reason' => ['nullable', 'required_if_accepted:suspended', 'string', 'max:200'],
        ]);

        $company->forceFill([
            'plan_id' => $data['plan_id'], 'is_active' => $data['is_active'],
            'suspended_at' => $data['suspended'] ? ($company->getAttribute('suspended_at') ?? now()) : null,
            'suspension_reason' => $data['suspended'] ? $data['suspension_reason'] : null,
        ])->save();
        $this->context->run($company->id, function () use ($data): void {
            activity('platform')->withProperties($data)->log('subscription_updated');
        });

        return back();
    }

    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $plan->update($request->validate([
            'name' => ['required', 'string', 'max:60'],
            'monthly_price' => ['required', 'integer', 'min:0', 'max:100000000'],
            'max_agencies' => ['required', 'integer', 'between:1,1000'],
            'max_users' => ['required', 'integer', 'between:1,10000'],
            'max_storage_mb' => ['nullable', 'integer', 'min:1'],
            'features' => ['present', 'array'],
            'features.*' => ['in:stock,contracts,reporting'],
            'is_active' => ['required', 'boolean'],
        ]));

        return back();
    }

    /** Règlement reçu hors ligne : la période est acquise, la suspension pour impayé levée. */
    public function pay(Request $request, SaasInvoice $saasInvoice): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', 'in:especes,wave,orange_money,virement'],
            'external_reference' => ['nullable', 'string', 'max:80'],
        ]);

        DB::transaction(function () use ($saasInvoice, $data): void {
            $locked = SaasInvoice::whereKey($saasInvoice->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'due', 409, 'Cette facture n’est plus à régler.');
            $locked->update([...$data, 'status' => 'paid', 'paid_at' => now()]);

            $tenant = Tenant::whereKey($locked->tenant_id)->lockForUpdate()->firstOrFail();
            $until = max((string) $tenant->getAttribute('paid_until'), $locked->period_end->toDateString());
            $overdue = SaasInvoice::where('tenant_id', $tenant->id)->where('status', 'due')->where('period_start', '<', now()->toDateString())->exists();
            $lift = ! $overdue && $tenant->getAttribute('suspension_reason') === RunSubscription::UNPAID;

            $tenant->forceFill(['paid_until' => $until, ...($lift ? ['suspended_at' => null, 'suspension_reason' => null] : [])])->save();
        });

        return back();
    }
}
