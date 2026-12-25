<?php

namespace App\Domains\Tickets\Actions;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Assignment;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Affecte ou réaffecte un technicien de l'agence du dossier. */
class AssignTicket
{
    public function __construct(private TransitionTicket $transition) {}

    public function handle(Ticket $ticket, User $technician, User $actor, ?int $version = null): void
    {
        DB::transaction(function () use ($ticket, $technician, $actor, $version): void {
            if ($technician->tenant_id !== $ticket->getAttribute('tenant_id') || ! $technician->is_active
                || ! $technician->can(Permission::WriteDiagnostics->value)
                || ! $technician->agencies()->whereKey($ticket->agency_id)->exists()) {
                $this->fail('Cette personne ne peut pas intervenir sur ce dossier.');
            }

            if (in_array($ticket->status, [TicketStatus::Received, TicketStatus::Ready, TicketStatus::Delivered, TicketStatus::Closed, TicketStatus::Cancelled], true)) {
                $this->fail('Ce dossier ne peut pas être affecté à cette étape.');
            }

            if ($ticket->status === TicketStatus::Qualified) {
                $this->transition->handle($ticket, TicketStatus::Assigned, $actor, expectedVersion: $version);
            }

            $ticket->forceFill(['technician_id' => $technician->id])->save();
            Assignment::create(['ticket_id' => $ticket->id, 'technician_id' => $technician->id, 'assigned_by_id' => $actor->id]);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['technician_id' => $message]);
    }
}
