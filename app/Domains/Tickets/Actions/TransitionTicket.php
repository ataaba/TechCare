<?php

namespace App\Domains\Tickets\Actions;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Planning\Models\PlannedSlot;
use App\Domains\Planning\Support\Sla;
use App\Domains\Reception\Models\Reception;
use App\Domains\Stock\Actions\StockLedger;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotifier;
use App\Domains\Warranty\Actions\IssueWarranties;
use App\Domains\WorkOrders\Actions\OpenWorkOrder;
use App\Domains\WorkOrders\Models\WorkOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Seul endroit qui change le statut d'un ticket. */
class TransitionTicket
{
    public function __construct(
        private WorkAuthorization $authorization,
        private TicketNotifier $notifier,
        private OpenWorkOrder $workOrders,
        private StockLedger $stock,
        private IssueWarranties $warranties,
        private Sla $sla,
    ) {}

    public function handle(Ticket $ticket, TicketStatus $to, ?User $actor, ?string $reason = null, ?int $expectedVersion = null): Ticket
    {
        return DB::transaction(function () use ($ticket, $to, $actor, $reason, $expectedVersion): Ticket {
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($expectedVersion !== null && $locked->version !== $expectedVersion) {
                $this->fail('Ce dossier a changé entre-temps. Rechargez la page.');
            }

            // Un dossier en attente reprend là où il s'était arrêté, sinon on contournerait le devis.
            $allowed = $from->isHold()
                ? [$locked->status_before_hold, TicketStatus::Cancelled]
                : $from->next();

            if (! in_array($to, $allowed, true)) {
                $this->fail("Passage impossible de « {$from->label()} » à « {$to->label()} ».");
            }

            if ($to->requiresReason() && blank($reason)) {
                $this->fail('Un motif est obligatoire.', 'reason');
            }

            // Un appareil déposé ne disparaît pas des dossiers : il faut le restituer avant de clôturer.
            if ($to === TicketStatus::Closed && Reception::where('ticket_id', $locked->id)->whereNull('returned_at')->exists()) {
                $this->fail("L'appareil n'a pas encore été restitué.");
            }

            $isException = false;

            if ($to === TicketStatus::InProgress && ! $from->isHold() && $from !== TicketStatus::QualityCheck
                && ! $this->authorization->isGranted($locked)) {
                if (! $actor?->can(Permission::AssignTickets->value) || blank($reason)) {
                    $this->fail('Aucun devis accepté : seul un responsable peut autoriser, avec un motif.', 'reason');
                }
                $isException = true;
            }

            $locked->forceFill([
                'status' => $to,
                'status_before_hold' => $to->isHold() ? $from : null,
                'version' => $locked->version + 1,
                'completed_at' => match ($to) {
                    TicketStatus::Ready => now(),
                    TicketStatus::Reopened => null,
                    default => $locked->completed_at,
                },
                'closed_at' => match ($to) {
                    TicketStatus::Closed => now(),
                    TicketStatus::Reopened => null,
                    default => $locked->closed_at,
                },
            ]);
            $this->sla->onTransition($locked, $to);
            $locked->save();

            $locked->statusEvents()->create([
                'from_status' => $from->value, 'to_status' => $to->value,
                'user_id' => $actor?->id, 'reason' => $reason, 'is_exception' => $isException,
            ]);

            // Intervention finie ou abandonnée : les réservations restantes sont libérées.
            if (in_array($to, [TicketStatus::Ready, TicketStatus::Closed, TicketStatus::Cancelled, TicketStatus::Unrepairable], true)) {
                $this->stock->release($locked->id);
            }

            // Les créneaux à venir d'un dossier abandonné libèrent le planning.
            if (in_array($to, [TicketStatus::Closed, TicketStatus::Cancelled], true)) {
                PlannedSlot::where('ticket_id', $locked->id)->where('status', 'planned')->get()->each->update(['status' => 'cancelled']);
            }

            if ($to === TicketStatus::Delivered) {
                $this->warranties->handle($locked);
            }

            if ($to === TicketStatus::InProgress) {
                $this->workOrders->handle($locked);
            }

            // Nouveau passage sous garantie : les contrôles précédents ne valent plus.
            if ($to === TicketStatus::Reopened) {
                $order = WorkOrder::where('ticket_id', $locked->id)->first();
                $order?->checklist()->get()->each->update(['done_at' => null, 'done_by_id' => null]);
                $order?->update(['completed_at' => null, 'signer_name' => null, 'signature_path' => null]);
            }

            $this->notifier->statusChanged($locked);
            $ticket->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    private function fail(string $message, string $field = 'status'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
