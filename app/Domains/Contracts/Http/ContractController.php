<?php

namespace App\Domains\Contracts\Http;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Contracts\Actions\SaveContract;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Customers\Models\Customer;
use App\Domains\Customers\Models\Equipment;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Identity\Enums\Role;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ContractController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize(Permission::ManageContracts->value);
        $user = $request->user();

        return Inertia::render('contracts/index', [
            'contracts' => Contract::query()
                ->when(! $user->hasRole(Role::Admin->value), fn ($q) => $q->whereIn('agency_id', $user->agencies()->pluck('agencies.id')))
                ->orderBy('ends_on')->paginate(30),
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'type', 'email']),
            'agencies' => Agency::where('is_active', true)
                ->when(! $user->hasRole(Role::Admin->value), fn ($q) => $q->whereIn('id', $user->agencies()->pluck('agencies.id')))
                ->orderBy('name')->get(['id', 'name']),
            'categories' => ServiceCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, Contract $contract, Balance $balance): Response
    {
        $this->authorizeContract($request, $contract);

        return Inertia::render('contracts/show', [
            'contract' => $contract->load(['sites', 'park']),
            'customer' => Customer::whereKey($contract->customer_id)->firstOrFail()->only(['id', 'name']),
            'equipments' => Equipment::where('customer_id', $contract->customer_id)->get(['id', 'brand', 'model', 'serial_number']),
            'tickets' => Ticket::where('contract_id', $contract->id)->latest('id')->limit(100)->get(['id', 'reference', 'status', 'created_at', 'due_at', 'completed_at']),
            'invoices' => Invoice::where('contract_id', $contract->id)->with(['lines', 'creditNotes'])->orderBy('id')->get(),
            'payments' => Payment::where('contract_id', $contract->id)->orderBy('id')->get(),
            'balance' => $balance->ofContract($contract->id),
        ]);
    }

    public function store(Request $request, SaveContract $save): RedirectResponse
    {
        Gate::authorize(Permission::ManageContracts->value);

        $data = $request->validate([
            'customer_id' => ['required', TenantRule::exists('customers')],
            'agency_id' => ['required', TenantRule::exists('agencies')->where('is_active', true)],
            'category_id' => ['required', TenantRule::exists('service_categories')->where('is_active', true)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'duration_months' => ['required', 'integer', 'between:1,120'],
            'auto_renew' => ['required', 'boolean'],
            'visit_every_months' => ['nullable', 'integer', 'between:1,24'],
            'billing_every_months' => ['nullable', 'integer', 'between:1,24'],
            'price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'coverage' => ['nullable', 'string', 'max:2000'],
            'exclusions' => ['nullable', 'string', 'max:2000'],
            'sla_hours' => ['nullable', 'integer', 'between:1,2000'],
            'max_interventions' => ['nullable', 'integer', 'between:1,1000'],
            'sites' => ['array', 'max:50'],
            'sites.*.name' => ['required', 'string', 'max:120'],
            'sites.*.address' => ['required', 'string', 'max:255'],
        ]);
        abort_unless($request->user()->hasRole(Role::Admin->value) || $request->user()->agencies()->whereKey($data['agency_id'])->exists(), 403);

        $save->create($data, $request->user());

        return back();
    }

    public function addEquipment(Request $request, Contract $contract, SaveContract $save): RedirectResponse
    {
        $this->authorizeContract($request, $contract);
        $data = $request->validate(['equipment_id' => ['required', 'string'], 'site_id' => ['nullable', 'string']]);
        $save->addEquipment($contract, $data['equipment_id'], $data['site_id'] ?? null);

        return back();
    }

    /** Résiliation : plus de visites ni de factures ; l'historique reste. */
    public function terminate(Request $request, Contract $contract): RedirectResponse
    {
        $this->authorizeContract($request, $contract);
        $contract->update(['status' => 'terminated', 'auto_renew' => false]);

        return back();
    }

    /** Rattache un dossier à un contrat : couverture, plafond et délai du contrat s'appliquent. */
    public function attach(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can(Permission::AssignTickets->value) || $request->user()->can(Permission::ManageContracts->value), 403);
        $data = $request->validate(['contract_id' => ['required', TenantRule::exists('contracts')]]);

        DB::transaction(function () use ($ticket, $data): void {
            $contract = Contract::whereKey($data['contract_id'])->lockForUpdate()->firstOrFail();
            $today = now(Tenant::whereKey($contract->tenant_id)->firstOrFail()->timezone)->toDateString();

            if ($contract->customer_id !== $ticket->getAttribute('customer_id') || $contract->status !== 'active'
                || $contract->ends_on->toDateString() < $today || $contract->starts_on->toDateString() > $today) {
                throw ValidationException::withMessages(['contract_id' => 'Ce contrat ne couvre pas ce client à cette date.']);
            }

            // Le plafond vaut par période contractuelle en cours ; les annulés ne comptent pas.
            $used = Ticket::where('contract_id', $contract->id)->whereKeyNot($ticket->id)->where('status', '!=', TicketStatus::Cancelled->value)
                ->where('created_at', '>=', $contract->ends_on->addDay()->subMonthsNoOverflow($contract->duration_months))->count();

            if ($contract->max_interventions !== null && $used >= $contract->max_interventions) {
                throw ValidationException::withMessages(['contract_id' => 'Le plafond d’interventions du contrat est atteint.']);
            }

            $ticket->forceFill(['contract_id' => $contract->id])->save();
        });

        return back();
    }

    /** Rapport mensuel remis au client : ni coûts ni notes internes. */
    public function report(Request $request, Contract $contract): HttpResponse
    {
        $this->authorizeContract($request, $contract);
        $month = $request->validate(['month' => ['required', 'date_format:Y-m']])['month'];
        $tenant = Tenant::whereKey($contract->tenant_id)->firstOrFail();
        $start = CarbonImmutable::parse($month.'-01', $tenant->timezone)->startOfDay();
        $period = [$start->utc(), $start->endOfMonth()->utc()];

        // Ouverts ou terminés pendant le mois.
        $tickets = Ticket::where('contract_id', $contract->id)
            ->where(fn ($q) => $q->whereBetween('created_at', $period)->orWhereBetween('completed_at', $period))
            ->orderBy('id')->get();

        return Pdf::loadView('pdf.contract-report', [
            'contract' => $contract, 'tenant' => $tenant, 'tickets' => $tickets, 'month' => $start,
            'issuer' => $tenant->issuer(), 'logo' => $tenant->logoDataUri(),
        ])->stream("{$contract->reference}-{$month}.pdf");
    }

    private function authorizeContract(Request $request, Contract $contract): void
    {
        Gate::authorize(Permission::ManageContracts->value);
        $user = $request->user();
        abort_unless($user->hasRole(Role::Admin->value) || $user->agencies()->whereKey($contract->agency_id)->exists(), 404);
    }
}
