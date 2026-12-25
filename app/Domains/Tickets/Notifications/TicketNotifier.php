<?php

namespace App\Domains\Tickets\Notifications;

use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\NotificationLog;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Journalise puis met en file, uniquement si la transaction en cours aboutit. */
class TicketNotifier
{
    public function send(Ticket $ticket, string $event, ?string $line = null): void
    {
        $log = NotificationLog::create(['ticket_id' => $ticket->id, 'event' => $event, 'recipient' => $ticket->contact_email]);
        $notification = new TicketNotification($ticket->id, $log->id, $event, $line);
        $email = $ticket->contact_email;

        DB::afterCommit(fn () => Notification::route('mail', $email)->notify($notification));
    }

    public function statusChanged(Ticket $ticket): void
    {
        match ($ticket->status) {
            TicketStatus::Ready => $this->send($ticket, 'ready'),
            TicketStatus::Closed => $this->send($ticket, 'survey'),
            // Le devis a son propre message ; les étapes internes ne sont pas annoncées.
            TicketStatus::QuotePending, TicketStatus::Qualified, TicketStatus::Assigned, TicketStatus::QualityCheck => null,
            default => $this->send($ticket, 'status', "Nouveau statut : {$ticket->status->label()}."),
        };
    }

    public static function markSent(NotificationSent $event): void
    {
        if ($event->notification instanceof TicketNotification) {
            NotificationLog::whereKey($event->notification->logId)->update(['status' => 'sent', 'sent_at' => now()]);
        }
    }
}
