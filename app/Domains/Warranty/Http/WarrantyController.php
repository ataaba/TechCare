<?php

namespace App\Domains\Warranty\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Warranty\Actions\HandleClaim;
use App\Domains\Warranty\Models\Warranty;
use App\Domains\Warranty\Models\WarrantyClaim;
use App\Domains\WorkOrders\Models\Consumable;
use App\Domains\WorkOrders\Models\TimeEntry;
use App\Domains\WorkOrders\Models\WorkOrder;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WarrantyController extends Controller
{
    public function show(Request $request, Ticket $ticket, HandleClaim $claims): Response
    {
        Gate::authorize('view', $ticket);
        $order = WorkOrder::where('ticket_id', $ticket->id)->first();
        // Les coûts ne sont montrés qu'aux responsables.
        $seesCosts = $request->user()->can(Permission::AssignTickets->value);

        return Inertia::render('warranty/ticket', [
            'ticket' => $ticket,
            'warranties' => Warranty::where('ticket_id', $ticket->id)->orderBy('id')->get(),
            'claims' => WarrantyClaim::where('ticket_id', $ticket->id)->orderBy('id')->get()->map(fn (WarrantyClaim $claim) => [
                ...$claim->only(['id', 'warranty_id', 'description', 'decision', 'decision_reason', 'created_at', 'decided_at']),
                'covered' => $claims->covered($claim),
                'cost' => $seesCosts && $claim->decision === 'accepted' ? $this->cost($claim, $order) : null,
            ]),
        ]);
    }

    public function store(Request $request, Ticket $ticket, HandleClaim $claims): RedirectResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can(Permission::CreateTickets->value), 403);

        $data = $request->validate(['warranty_id' => ['nullable', 'string'], 'description' => ['required', 'string', 'max:2000']]);
        $claims->open($ticket, $data['warranty_id'] ?? null, $data['description'], $request->user());

        return back();
    }

    public function decide(Request $request, WarrantyClaim $claim, HandleClaim $claims): RedirectResponse
    {
        $this->authorizeDecision($request, $claim);
        $data = $request->validate(['accept' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:500']]);
        $claims->decide($claim, $request->boolean('accept'), $data['reason'] ?? null, $request->user());

        return back();
    }

    public function extraCost(Request $request, WarrantyClaim $claim): RedirectResponse
    {
        $this->authorizeDecision($request, $claim);
        $claim->update($request->validate(['extra_cost' => ['required', 'integer', 'min:0', 'max:1000000000']]));

        return back();
    }

    private function authorizeDecision(Request $request, WarrantyClaim $claim): void
    {
        Gate::authorize('view', Ticket::whereKey($claim->ticket_id)->firstOrFail());
        abort_unless($request->user()->can(Permission::AssignTickets->value), 403);
    }

    /**
     * Coût SAV : pièces et temps saisis depuis la prise en charge, plus les frais ajoutés.
     *
     * @return array{parts: int, minutes: int, extra: int}
     */
    private function cost(WarrantyClaim $claim, ?WorkOrder $order): array
    {
        $since = fn ($query) => $query->where('work_order_id', $order?->id)->where('created_at', '>=', $claim->decided_at);

        return [
            'parts' => (int) $since(Consumable::query())->get()
                ->sum(fn (Consumable $c) => intdiv($c->getAttribute('unit_cost') * $c->getAttribute('quantity_milli'), 1000)),
            'minutes' => (int) $since(TimeEntry::query())->sum('minutes'),
            'extra' => $claim->extra_cost,
        ];
    }
}
