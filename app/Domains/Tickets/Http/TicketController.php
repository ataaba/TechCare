<?php

namespace App\Domains\Tickets\Http;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Diagnostics\Actions\SaveDiagnostic;
use App\Domains\Diagnostics\Models\Diagnostic;
use App\Domains\Diagnostics\Models\DiagnosticRevision;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Quotes\Actions\SaveQuoteDraft;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Reception\Models\CustodyTransfer;
use App\Domains\Reception\Models\Handover;
use App\Domains\Reception\Models\Reception;
use App\Domains\Reporting\Models\SatisfactionResponse;
use App\Domains\Tenancy\Models\Agency;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Actions\AssignTicket;
use App\Domains\Tickets\Actions\CreateRequest;
use App\Domains\Tickets\Actions\QualifyTicket;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotifier;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TicketController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(TicketStatus::class)],
            'search' => ['nullable', 'string', 'max:80'],
            'technician_id' => ['nullable', 'string'],
            'priority' => ['nullable', 'in:basse,normale,haute,urgente'],
            'agency_id' => ['nullable', 'string'],
            'overdue' => ['nullable', 'boolean'],
            'awaiting_reply' => ['nullable', 'boolean'],
        ]);

        // Message du client resté sans réponse visible.
        $unanswered = fn ($q) => $q->where('is_internal', false)->whereNull('user_id')
            ->whereNotExists(fn ($later) => $later->from('ticket_messages as reply')
                ->whereColumn('reply.ticket_id', 'ticket_messages.ticket_id')
                ->whereColumn('reply.id', '>', 'ticket_messages.id')
                ->whereNotNull('reply.user_id')->where('reply.is_internal', false));

        return Inertia::render('tickets/index', [
            'filters' => $filters,
            // Pour ouvrir un dossier depuis la liste.
            'categories' => ServiceCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'agencies' => Agency::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'tickets' => Ticket::visibleTo($request->user())
                ->with(['customer:id,name,phone', 'technician:id,name', 'category:id,name'])
                ->withExists(['messages as awaiting_reply' => $unanswered])
                ->when($filters['priority'] ?? null, fn ($q, $v) => $q->where('priority', $v))
                ->when($filters['agency_id'] ?? null, fn ($q, $v) => $q->where('agency_id', $v))
                ->when($filters['awaiting_reply'] ?? false, fn ($q) => $q->whereHas('messages', $unanswered))
                ->when($filters['overdue'] ?? false, fn ($q) => $q->overdue())
                ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
                ->when($filters['technician_id'] ?? null, fn ($q, $v) => $q->where('technician_id', $v))
                ->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q
                    ->whereLike('reference', "%{$v}%")->orWhereLike('contact_name', "%{$v}%")->orWhereLike('contact_phone', "%{$v}%")))
                ->latest('id')
                ->paginate(30)
                ->withQueryString(),
        ]);
    }

    public function show(Ticket $ticket): Response
    {
        Gate::authorize('view', $ticket);

        $user = request()->user();
        $next = $ticket->status->isHold() ? array_filter([$ticket->status_before_hold, TicketStatus::Cancelled]) : $ticket->status->next();

        return Inertia::render('tickets/show', [
            // Les seuls changements de statut que cette personne peut choisir ; le serveur les revérifie.
            'transitions' => array_values(array_map(
                fn (TicketStatus $to) => ['value' => $to->value, 'label' => $to->label(), 'needsReason' => $to->requiresReason()],
                array_filter($next, fn (TicketStatus $to) => $user->can('transition', [$ticket, $to])),
            )),
            'ticket' => $ticket->load(['customer', 'equipment', 'category:id,name', 'technician:id,name', 'statusEvents.author:id,name', 'messages.author:id,name', 'media']),
            'diagnosticOpen' => SaveDiagnostic::accepts($ticket),
            'quoteOpen' => SaveQuoteDraft::accepts($ticket),
            'satisfaction' => SatisfactionResponse::where('ticket_id', $ticket->id)->first(['rating', 'comment', 'created_at']),
            'quote' => Quote::where('ticket_id', $ticket->id)->with('versions.lines')->first(),
            // Pour composer un devis : seulement ce qui est encore proposable.
            'catalogItems' => CatalogItem::where('is_active', true)->orderBy('name')->get(['id', 'type', 'name', 'reference', 'unit_price', 'tax_id']),
            'taxes' => Tax::where('is_active', true)->orderBy('name')->get(['id', 'name', 'rate_bps', 'is_default']),
            'receptions' => Reception::where('ticket_id', $ticket->id)->orderBy('id')->get(),
            'handovers' => Handover::where('ticket_id', $ticket->id)->orderBy('id')->get(),
            'custodyTransfers' => CustodyTransfer::where('ticket_id', $ticket->id)->orderBy('id')->get(),
            'diagnostic' => ($diagnostic = Diagnostic::where('ticket_id', $ticket->id)->first()),
            'diagnosticRevisions' => $diagnostic
                ? DiagnosticRevision::where('diagnostic_id', $diagnostic->id)->orderBy('id')->get()
                : [],
            'technicians' => User::forCurrentTenant()->where('is_active', true)
                ->whereHas('agencies', fn ($q) => $q->whereKey($ticket->agency_id))->orderBy('name')->get()
                ->filter(fn (User $u) => $u->can(Permission::WriteDiagnostics->value))
                ->map->only(['id', 'name'])->values(),
            'agencies' => Agency::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'categories' => ServiceCategory::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            // Contrat du dossier, et ceux qui couvrent ce client aujourd'hui.
            'contract' => $ticket->getAttribute('contract_id') ? Contract::whereKey($ticket->getAttribute('contract_id'))->first(['id', 'reference']) : null,
            'contracts' => $user->can(Permission::AssignTickets->value) || $user->can(Permission::ManageContracts->value)
                ? Contract::where('customer_id', $ticket->getAttribute('customer_id'))->where('status', 'active')
                    ->whereDate('starts_on', '<=', now())->whereDate('ends_on', '>=', now())->get(['id', 'reference'])
                : [],
        ]);
    }

    public function store(Request $request, CreateRequest $create): RedirectResponse
    {
        Gate::authorize('create', Ticket::class);

        $data = $request->validate([...RequestRules::all(), 'equipment_id' => ['nullable', TenantRule::exists('equipments')]]);
        $ticket = $create->handle($data, $request->user());

        return to_route('tickets.show', $ticket);
    }

    public function qualify(Request $request, Ticket $ticket, QualifyTicket $qualify): RedirectResponse
    {
        Gate::authorize('assign', $ticket);

        $data = $request->validate([
            'priority' => ['required', 'in:basse,normale,haute,urgente'],
            'category_id' => ['required', TenantRule::exists('service_categories')->where('is_active', true)],
            'agency_id' => ['required', TenantRule::exists('agencies')->where('is_active', true)],
            'service_mode' => ['required', 'in:atelier,site,distance,collecte'],
            'address' => ['nullable', 'required_if:service_mode,site,collecte', 'string', 'max:255'],
            'version' => ['required', 'integer'],
        ]);

        $qualify->handle($ticket, [
            'priority' => $request->string('priority')->toString(),
            'category_id' => $request->string('category_id')->toString(),
            'agency_id' => $request->string('agency_id')->toString(),
            'service_mode' => $request->string('service_mode')->toString(),
            'address' => $data['address'] ?? null,
        ], $request->user(), (int) $data['version']);

        return back();
    }

    public function assign(Request $request, Ticket $ticket, AssignTicket $assign): RedirectResponse
    {
        Gate::authorize('assign', $ticket);

        $data = $request->validate(['technician_id' => ['required', TenantRule::exists('users')], 'version' => ['required', 'integer']]);

        $assign->handle($ticket, User::forCurrentTenant()->findOrFail($request->string('technician_id')->toString()), $request->user(), (int) $data['version']);

        return back();
    }

    public function transition(Request $request, Ticket $ticket, TransitionTicket $transition): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(TicketStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'version' => ['required', 'integer'],
        ]);
        $to = TicketStatus::from($data['status']);

        Gate::authorize('transition', [$ticket, $to]);
        $transition->handle($ticket, $to, $request->user(), $data['reason'] ?? null, (int) $data['version']);

        return back();
    }

    public function appointment(Request $request, Ticket $ticket, TicketNotifier $notifier): RedirectResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can(Permission::CreateTickets->value), 403);

        // Vide : le rendez-vous est annulé.
        $data = $request->validate(['appointment_at' => ['present', 'nullable', 'date']]);

        if (in_array($ticket->status, [TicketStatus::Delivered, TicketStatus::Closed, TicketStatus::Cancelled], true)) {
            throw ValidationException::withMessages(['appointment_at' => 'Ce dossier est terminé.']);
        }

        $tenant = Tenant::findOrFail($ticket->tenant_id);
        // Sans indication de fuseau, l'heure saisie est celle de l'entreprise.
        $at = $data['appointment_at'] === null ? null : Carbon::parse($data['appointment_at'], $tenant->timezone)->utc();

        if ($at?->isPast()) {
            throw ValidationException::withMessages(['appointment_at' => 'Le rendez-vous doit être à venir.']);
        }

        DB::transaction(function () use ($ticket, $tenant, $at, $notifier): void {
            if ($at === null && $ticket->appointment_at === null) {
                return;
            }

            $ticket->update(['appointment_at' => $at]);
            $notifier->send($ticket, 'appointment', $at === null
                ? 'Votre rendez-vous est annulé.'
                : 'Date : '.$tenant->localTime($at, 'd/m/Y à H:i'));
        });

        return back();
    }

    public function message(Request $request, Ticket $ticket, TicketNotifier $notifier): RedirectResponse
    {
        Gate::authorize('view', $ticket);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000'], 'is_internal' => ['required', 'boolean']]);

        DB::transaction(function () use ($request, $ticket, $data, $notifier): void {
            $ticket->messages()->create([...$data, 'user_id' => $request->user()->id]);

            // Le texte reste dans le suivi : l'e-mail prévient seulement.
            if (! $request->boolean('is_internal')) {
                $notifier->send($ticket, 'message');
            }
        });

        return back();
    }
}
