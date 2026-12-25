<?php

namespace App\Domains\Tickets\Notifications;

use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Models\NotificationLog;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Throwable;

/** E-mail au client : aucune donnée sensible, seulement la référence et un lien. */
class TicketNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public string $ticketId, public string $logId, public string $event, public ?string $line = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $ticket = Ticket::findOrFail($this->ticketId);
        $tenant = Tenant::findOrFail($ticket->tenant_id);

        $subjects = [
            'received' => 'Nous avons reçu votre demande',
            'status' => 'Votre dossier avance',
            'ready' => 'Votre appareil est prêt',
            'appointment' => 'Votre rendez-vous',
            'quote' => 'Votre devis est disponible',
            'receipt' => 'Votre reçu',
            'balance' => 'Solde à régler',
            'survey' => 'Votre avis nous intéresse',
            'message' => 'Vous avez un nouveau message',
        ];

        // Variables disponibles dans les modèles de l'entreprise.
        $fill = fn (string $text): string => strtr($text, [
            '{client}' => $ticket->contact_name, '{reference}' => $ticket->reference, '{entreprise}' => $tenant->name,
        ]);
        $subject = $fill($tenant->setting("notifications.{$this->event}.subject") ?: "{entreprise} — {$subjects[$this->event]} ({reference})");

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting("Bonjour {$ticket->contact_name},")
            ->line($fill($tenant->setting("notifications.{$this->event}.intro") ?: $subjects[$this->event].'.'));

        if ($this->line !== null) {
            $mail->line($this->line);
        }

        return $mail->action('Suivre mon dossier', URL::temporarySignedRoute(
            'client.access', now()->addDays(7), ['tenant' => $tenant->slug, 'ticket' => $ticket->id],
        ));
    }

    public function failed(Throwable $exception): void
    {
        NotificationLog::whereKey($this->logId)->update(['status' => 'failed']);
    }
}
