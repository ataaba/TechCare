<?php

namespace App\Domains\Planning\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Identity\Enums\Role;
use App\Domains\Planning\Actions\PlanSlot;
use App\Domains\Planning\Models\PlannedSlot;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PlanningController extends Controller
{
    /** Calendrier : chacun voit les créneaux des dossiers qu'il a le droit de voir, et les siens. */
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'technician_id' => ['nullable', 'string'],
        ]);
        $user = $request->user();
        $timezone = Tenant::whereKey($user->tenant_id)->firstOrFail()->timezone;
        $from = CarbonImmutable::parse($filters['from'] ?? now($timezone)->toDateString(), $timezone)->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? $from->addDays(6)->toDateString(), $timezone)->endOfDay()->min($from->addDays(62));

        $slots = PlannedSlot::where('starts_at', '<=', $to->utc())->where('ends_at', '>=', $from->utc())
            ->where(fn ($q) => $q->where('technician_id', $user->id)->orWhereIn('ticket_id', Ticket::visibleTo($user)->select('id')))
            ->when($filters['technician_id'] ?? null, fn ($q, $v) => $q->where('technician_id', $v))
            ->orderBy('starts_at')->get();

        return Inertia::render('planning/index', [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'slots' => $slots,
            'tickets' => Ticket::whereIn('id', $slots->pluck('ticket_id'))->get(['id', 'reference', 'contact_name', 'contact_phone']),
            'technicians' => User::forCurrentTenant()->role(Role::Technician->value)->orderBy('name')->get()->map->only(['id', 'name']),
            // Dossiers encore ouverts, à planifier.
            'openTickets' => Ticket::visibleTo($user)
                ->whereNotIn('status', [TicketStatus::Delivered->value, TicketStatus::Closed->value, TicketStatus::Cancelled->value])
                ->latest('id')->limit(200)->get(['id', 'reference', 'contact_name', 'address']),
            // Alertes de retard.
            'overdue' => Ticket::visibleTo($user)->overdue()->orderBy('due_at')->limit(50)->get(['id', 'reference', 'due_at', 'technician_id']),
        ]);
    }

    public function store(Request $request, Ticket $ticket, PlanSlot $plan): RedirectResponse
    {
        $this->authorizePlanning($request, $ticket);
        $plan->handle($ticket, $this->data($request), $request->user(), notify: $request->boolean('notify'));

        return back();
    }

    public function update(Request $request, PlannedSlot $slot, PlanSlot $plan): RedirectResponse
    {
        $ticket = Ticket::whereKey($slot->ticket_id)->firstOrFail();
        $this->authorizePlanning($request, $ticket);
        $plan->handle($ticket, $this->data($request), $request->user(), $slot, $request->boolean('notify'));

        return back();
    }

    public function status(Request $request, PlannedSlot $slot): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:done,cancelled']]);

        // Le technicien clôt ses propres créneaux ; l'annulation revient à ceux qui planifient.
        if (! ($slot->technician_id === $request->user()->id && $data['status'] === 'done')) {
            $this->authorizePlanning($request, Ticket::whereKey($slot->ticket_id)->firstOrFail());
        }

        abort_unless($slot->status === 'planned', 409, 'Ce créneau est déjà clos.');
        $slot->update($data);

        return back();
    }

    /** @return array{technician_id: string, kind: string, starts_at: string, ends_at: string, address?: ?string, fee?: ?int, notes?: ?string} */
    private function data(Request $request): array
    {
        /** @var array{technician_id: string, kind: string, starts_at: string, ends_at: string, address?: ?string, fee?: ?int, notes?: ?string} $data */
        $data = $request->validate([
            'technician_id' => ['required', TenantRule::exists('users')],
            'kind' => ['required', 'in:atelier,site,collecte,livraison'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date'],
            'address' => ['nullable', 'required_if:kind,site,collecte,livraison', 'string', 'max:255'],
            'fee' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        return $data;
    }

    private function authorizePlanning(Request $request, Ticket $ticket): void
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can(Permission::AssignTickets->value) || $request->user()->can(Permission::CreateTickets->value), 403);
    }
}
