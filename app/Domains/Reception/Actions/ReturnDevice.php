<?php

namespace App\Domains\Reception\Actions;

use App\Domains\Reception\Models\Handover;
use App\Domains\Reception\Models\Reception;
use App\Domains\Support\Signature;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Restitution de l'appareil, ou signature de fin pour une intervention sur site. */
class ReturnDevice
{
    public function __construct(private TransitionTicket $transition) {}

    public function handle(Ticket $ticket, string $recipient, string $signature, User $actor): void
    {
        DB::transaction(function () use ($ticket, $recipient, $signature, $actor): void {
            Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $reception = Reception::where('ticket_id', $ticket->id)->latest('id')->first();
            $cancelledWithDevice = $ticket->status === TicketStatus::Cancelled && $reception && ! $reception->returned_at;

            if ($ticket->status !== TicketStatus::Ready && ! $cancelledWithDevice) {
                throw ValidationException::withMessages(['ticket' => "Ce dossier n'est pas prêt à être restitué."]);
            }

            Handover::create([
                'ticket_id' => $ticket->id, 'user_id' => $actor->id, 'recipient_name' => $recipient,
                'signature_path' => Signature::store($signature, $ticket->tenant_id),
            ]);
            $reception?->update(['returned_at' => now()]);

            if (! $cancelledWithDevice) {
                $this->transition->handle($ticket, TicketStatus::Delivered, $actor);
            }
        });
    }
}
