<?php

namespace App\Domains\Planning\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Interne : la référence seulement, aucune donnée du client. */
class OverdueNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $ticketId, public string $reference) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Délai dépassé : {$this->reference}")
            ->line("Le dossier {$this->reference} a dépassé son délai cible.")
            ->action('Ouvrir le dossier', route('tickets.show', $this->ticketId));
    }
}
