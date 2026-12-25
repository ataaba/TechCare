<?php

namespace App\Domains\WorkOrders\Actions;

use App\Domains\Support\Signature;
use App\Domains\Tickets\Actions\TransitionTicket;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** INT-05 : checklist terminée et rapport, puis envoi au contrôle qualité. */
class CompleteWork
{
    public function __construct(private OpenWorkOrder $open, private TransitionTicket $transition) {}

    /** @param  array{signer_name?: string|null, signature?: string|null}  $proof  signature facultative du client */
    public function handle(Ticket $ticket, string $report, User $actor, array $proof = []): void
    {
        DB::transaction(function () use ($ticket, $report, $actor, $proof): void {
            $order = $this->open->handle($ticket);

            if ($order->checklist()->whereNull('done_at')->exists()) {
                throw ValidationException::withMessages(['checklist' => "La checklist n'est pas terminée."]);
            }

            $signature = $proof['signature'] ?? null;
            $order->update([
                'report' => $report, 'completed_at' => now(),
                'signer_name' => $signature ? ($proof['signer_name'] ?? $ticket->contact_name) : null,
                'signature_path' => $signature ? Signature::store($signature, $ticket->tenant_id) : null,
            ]);
            $this->transition->handle($ticket, TicketStatus::QualityCheck, $actor);
        });
    }
}
