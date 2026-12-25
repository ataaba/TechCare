<?php

namespace App\Domains\Identity\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class UserInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public const VALID_HOURS = 72;

    /** @return list<string> */
    public function via(User $user): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        $url = URL::temporarySignedRoute('invitation.accept', now()->addHours(self::VALID_HOURS), ['user' => $user->id]);

        return (new MailMessage)
            ->subject('Votre accès à '.config('app.name'))
            ->greeting("Bonjour {$user->name},")
            ->line('Un compte vient de vous être ouvert.')
            ->action('Choisir mon mot de passe', $url)
            ->line('Ce lien expire dans '.self::VALID_HOURS.' heures.');
    }
}
