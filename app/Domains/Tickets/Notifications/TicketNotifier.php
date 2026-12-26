<?php

namespace App\Domains\Tickets\Notifications;

use App\Domains\Customers\Models\Customer;
use App\Domains\Messaging\Jobs\SendTextMessage;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\NotificationLog;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Journalise puis met en file, uniquement si la transaction en cours aboutit. */
class TicketNotifier
{
    private const SHORT = [
        'received' => 'demande reçue', 'status' => 'votre dossier avance', 'ready' => 'votre appareil est prêt',
        'appointment' => 'rendez-vous', 'quote' => 'devis disponible', 'receipt' => 'paiement reçu',
        'balance' => 'solde à régler', 'survey' => 'votre avis nous intéresse', 'message' => 'nouveau message',
    ];

    public function send(Ticket $ticket, string $event, ?string $line = null): void
    {
        $log = NotificationLog::create(['ticket_id' => $ticket->id, 'event' => $event, 'recipient' => $ticket->contact_email]);
        $notification = new TicketNotification($ticket->id, $log->id, $event, $line);
        $email = $ticket->contact_email;

        DB::afterCommit(fn () => Notification::route('mail', $email)->notify($notification));
        $this->text($ticket, $event);
    }

    /** NOT-01 : en plus de l'e-mail, si le client le préfère et si l'entreprise a activé le canal. */
    private function text(Ticket $ticket, string $event): void
    {
        $channel = Customer::whereKey($ticket->getAttribute('customer_id'))->value('contact_preference');

        if (! in_array($channel, ['sms', 'whatsapp'], true)) {
            return;
        }

        $tenant = Tenant::whereKey($ticket->tenant_id)->firstOrFail();

        if (! $tenant->setting("messaging.{$channel}", false)) {
            return;
        }

        // Ni montant ni détail : la référence suffit, le reste est dans le suivi.
        $text = "{$tenant->name} : ".self::SHORT[$event]." (dossier {$ticket->reference}). Détails par e-mail.";
        $log = NotificationLog::create(['ticket_id' => $ticket->id, 'event' => $event, 'channel' => $channel, 'recipient' => $ticket->contact_phone]);
        SendTextMessage::dispatch($log->id, $channel, $ticket->contact_phone, $text)->afterCommit();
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
