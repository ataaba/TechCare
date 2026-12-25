<?php

namespace App\Domains\WorkOrders\Actions;

use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\WorkOrders\Models\QualityCheck;
use App\Domains\WorkOrders\Models\WorkOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Réussi : prêt. Échoué : retour en intervention avec un motif. */
class ControlQuality
{
    public function __construct(private TransitionTicket $transition) {}

    public function handle(Ticket $ticket, bool $passed, ?string $notes, User $actor): void
    {
        DB::transaction(function () use ($ticket, $passed, $notes, $actor): void {
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== TicketStatus::QualityCheck) {
                throw ValidationException::withMessages(['ticket' => "Ce dossier n'attend pas de contrôle."]);
            }

            QualityCheck::create(['ticket_id' => $ticket->id, 'checked_by_id' => $actor->id, 'passed' => $passed, 'notes' => $notes]);
            // Échec : le travail et la signature sont à refaire.
            if (! $passed) {
                WorkOrder::where('ticket_id', $ticket->id)->first()
                    ?->update(['completed_at' => null, 'signer_name' => null, 'signature_path' => null]);
            }

            $this->transition->handle($ticket, $passed ? TicketStatus::Ready : TicketStatus::InProgress, $actor, $notes);
        });
    }
}
