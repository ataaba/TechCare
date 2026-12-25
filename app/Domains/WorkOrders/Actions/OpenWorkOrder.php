<?php

namespace App\Domains\WorkOrders\Actions;

use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\WorkOrders\Models\WorkOrder;
use Illuminate\Validation\ValidationException;

/** Ordre de travail du dossier, créé avec la checklist de son métier. À appeler dans une transaction. */
class OpenWorkOrder
{
    public function handle(Ticket $ticket): WorkOrder
    {
        $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== TicketStatus::InProgress) {
            throw ValidationException::withMessages(['ticket' => "L'intervention n'est pas en cours."]);
        }

        $order = WorkOrder::firstOrCreate(['ticket_id' => $locked->id]);

        if ($order->wasRecentlyCreated) {
            $tenant = Tenant::findOrFail($locked->tenant_id);

            foreach ((array) $tenant->setting('checklists.'.$locked->getAttribute('category_id'), []) as $label) {
                $order->checklist()->create(['label' => $label]);
            }
        }

        return $order;
    }
}
