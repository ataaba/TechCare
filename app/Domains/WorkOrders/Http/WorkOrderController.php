<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Catalog\Models\CatalogItem;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Media\Models\Media;
use App\Domains\Support\Signature;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\WorkOrders\Actions\CompleteWork;
use App\Domains\WorkOrders\Actions\ControlQuality;
use App\Domains\WorkOrders\Actions\OpenWorkOrder;
use App\Domains\WorkOrders\Models\ChecklistItem;
use App\Domains\WorkOrders\Models\Consumable;
use App\Domains\WorkOrders\Models\QualityCheck;
use App\Domains\WorkOrders\Models\TimeEntry;
use App\Domains\WorkOrders\Models\WorkOrder;
use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class WorkOrderController extends Controller
{
    public function show(Ticket $ticket): Response
    {
        Gate::authorize('view', $ticket);

        return Inertia::render('tickets/work-order', [
            'ticket' => $ticket,
            'workOrder' => WorkOrder::where('ticket_id', $ticket->id)
                ->with(['checklist.doneBy:id,name', 'timeEntries.author:id,name', 'consumables'])->first(),
            'qualityChecks' => QualityCheck::where('ticket_id', $ticket->id)->orderBy('id')->get(),
            'photos' => Media::where('ticket_id', $ticket->id)->whereIn('stage', ['before', 'after'])->orderBy('id')->get(),
            'catalogItems' => CatalogItem::where('is_active', true)->orderBy('name')->get(['id', 'type', 'name', 'reference']),
        ]);
    }

    public function addChecklistItem(Request $request, Ticket $ticket, OpenWorkOrder $open): RedirectResponse
    {
        $this->authorizeWork($request, $ticket);
        $data = $request->validate(['label' => ['required', 'string', 'max:200']]);

        DB::transaction(fn () => $open->handle($ticket)->checklist()->create($data));

        return back();
    }

    public function check(Request $request, ChecklistItem $item): RedirectResponse
    {
        $order = WorkOrder::findOrFail($item->work_order_id);
        $this->authorizeWork($request, Ticket::findOrFail($order->ticket_id));
        $this->ensureInProgress($order);

        $done = (bool) $request->validate(['done' => ['required', 'boolean']])['done'];
        $item->update(['done_at' => $done ? now() : null, 'done_by_id' => $done ? $request->user()->id : null]);

        return back();
    }

    public function addTime(Request $request, Ticket $ticket, OpenWorkOrder $open): RedirectResponse
    {
        $this->authorizeWork($request, $ticket);

        $today = now(Tenant::findOrFail($ticket->tenant_id)->timezone)->toDateString();
        $data = $request->validate([
            'minutes' => ['required', 'integer', 'between:1,1440'],
            'spent_on' => ['required', 'date', 'before_or_equal:'.$today],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(fn () => $open->handle($ticket)->timeEntries()->create([...$data, 'user_id' => $request->user()->id]));

        return back();
    }

    public function addConsumable(Request $request, Ticket $ticket, OpenWorkOrder $open): RedirectResponse
    {
        $this->authorizeWork($request, $ticket);

        $data = $request->validate([
            'catalog_item_id' => ['nullable', TenantRule::exists('catalog_items')->where('is_active', true)],
            'label' => ['required_without:catalog_item_id', 'nullable', 'string', 'max:255'],
            'quantity_milli' => ['required', 'integer', 'min:1', 'max:1000000'],
            'unit_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $data['label'] ??= CatalogItem::findOrFail($request->string('catalog_item_id')->toString())->name;
        $data['unit_cost'] ??= 0;

        DB::transaction(fn () => $open->handle($ticket)->consumables()->create($data));

        return back();
    }

    public function complete(Request $request, Ticket $ticket, CompleteWork $complete): RedirectResponse
    {
        $this->authorizeWork($request, $ticket);
        $request->validate([
            'report' => ['required', 'string', 'max:5000'],
            'signer_name' => ['nullable', 'string', 'max:255'],
            'signature' => ['nullable', 'string'],
        ]);
        $complete->handle($ticket, $request->string('report')->toString(), $request->user(), [
            'signer_name' => $request->input('signer_name'), 'signature' => $request->input('signature'),
        ]);

        return back();
    }

    public function control(Request $request, Ticket $ticket, ControlQuality $control): RedirectResponse
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can(Permission::ControlQuality->value), 403);

        $data = $request->validate([
            'passed' => ['required', 'boolean'],
            'notes' => ['required_if_declined:passed', 'nullable', 'string', 'max:500'],
        ]);

        $control->handle($ticket, $request->boolean('passed'), $data['notes'] ?? null, $request->user());

        return back();
    }

    public function removeChecklistItem(Request $request, ChecklistItem $item): RedirectResponse
    {
        $order = $this->orderForCorrection($request, $item->work_order_id);
        // Les points du modèle restent ; on ne retire que ce qui a été ajouté à la main.
        $template = (array) Tenant::whereKey($order->getAttribute('tenant_id'))->firstOrFail()
            ->setting('checklists.'.Ticket::findOrFail($order->ticket_id)->getAttribute('category_id'), []);
        abort_if(in_array($item->getAttribute('label'), $template, true), 409, 'Ce point fait partie du modèle.');
        $item->delete();

        return back();
    }

    public function removeTime(Request $request, TimeEntry $entry): RedirectResponse
    {
        $this->orderForCorrection($request, $entry->getAttribute('work_order_id'));
        // Chacun corrige ses heures ; un responsable corrige celles de tous.
        abort_unless($entry->getAttribute('user_id') === $request->user()->id
            || $request->user()->can(Permission::ControlQuality->value), 403);
        $entry->delete();

        return back();
    }

    public function removeConsumable(Request $request, Consumable $consumable): RedirectResponse
    {
        $this->orderForCorrection($request, $consumable->getAttribute('work_order_id'));
        $consumable->delete();

        return back();
    }

    /** Compte rendu remis au client : ni coûts ni notes internes. */
    public function report(Ticket $ticket): HttpResponse
    {
        Gate::authorize('view', $ticket);
        $order = WorkOrder::where('ticket_id', $ticket->id)->whereNotNull('completed_at')->firstOrFail();
        $tenant = Tenant::findOrFail($ticket->tenant_id);

        return Pdf::loadView('pdf.work-report', [
            'ticket' => $ticket, 'tenant' => $tenant, 'order' => $order,
            'checklist' => $order->checklist()->get(),
            'minutes' => (int) $order->timeEntries()->sum('minutes'),
            'signature' => $order->getAttribute('signature_path') ? Signature::dataUri($order->getAttribute('signature_path')) : null,
        ])->setPaper('a4')->stream("intervention-{$ticket->reference}.pdf");
    }

    private function orderForCorrection(Request $request, string $orderId): WorkOrder
    {
        $order = WorkOrder::findOrFail($orderId);
        $this->authorizeWork($request, Ticket::findOrFail($order->ticket_id));
        $this->ensureInProgress($order);

        return $order;
    }

    private function ensureInProgress(WorkOrder $order): void
    {
        abort_unless(Ticket::findOrFail($order->ticket_id)->status === TicketStatus::InProgress, 409, "L'intervention n'est pas en cours.");
    }

    private function authorizeWork(Request $request, Ticket $ticket): void
    {
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can(Permission::WriteWorkOrders->value), 403);
    }
}
