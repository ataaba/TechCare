<?php

namespace App\Domains\Api\Http;

use App\Domains\Tickets\Models\Ticket;

/** Champs exposés au personnel : la liste est explicite, rien n'apparaît par accident. */
class TicketData
{
    /** @return array<string, mixed> */
    public static function of(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'reference' => $ticket->reference,
            'status' => $ticket->status->value,
            'version' => $ticket->version,
            'priority' => $ticket->getAttribute('priority'),
            'service_mode' => $ticket->getAttribute('service_mode'),
            'description' => $ticket->getAttribute('description'),
            'customer_id' => $ticket->getAttribute('customer_id'),
            'agency_id' => $ticket->agency_id,
            'category_id' => $ticket->getAttribute('category_id'),
            'technician_id' => $ticket->getAttribute('technician_id'),
            'contact_name' => $ticket->contact_name,
            'contact_phone' => $ticket->contact_phone,
            'appointment_at' => $ticket->appointment_at?->toIso8601String(),
            'due_at' => $ticket->getAttribute('due_at'),
            'created_at' => $ticket->getAttribute('created_at'),
        ];
    }
}
