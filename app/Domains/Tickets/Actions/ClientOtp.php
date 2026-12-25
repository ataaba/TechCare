<?php

namespace App\Domains\Tickets\Actions;

use App\Domains\Customers\Support\PhoneNumber;
use App\Domains\Tickets\Models\OtpCode;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\OtpNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

/** Code à 6 chiffres envoyé à l'adresse du dossier : 10 minutes, 5 essais. */
class ClientOtp
{
    private const MAX_ATTEMPTS = 5;

    public function request(string $reference, string $phone): void
    {
        $ticket = $this->find($reference, $phone);

        if ($ticket === null) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        OtpCode::where('ticket_id', $ticket->id)->delete();
        OtpCode::create(['ticket_id' => $ticket->id, 'code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(10)]);

        Notification::route('mail', $ticket->contact_email)->notify(new OtpNotification($code, $ticket->reference));
    }

    public function verify(string $reference, string $phone, string $code): ?Ticket
    {
        $ticket = $this->find($reference, $phone);
        $otp = $ticket ? OtpCode::where('ticket_id', $ticket->id)->whereNull('consumed_at')->where('expires_at', '>', now())->first() : null;

        if ($otp === null) {
            return null;
        }

        // Le compteur monte avant la comparaison : des essais simultanés ne le contournent pas.
        $counted = OtpCode::whereKey($otp->id)->where('attempts', '<', self::MAX_ATTEMPTS)->increment('attempts');

        if (! $counted || ! Hash::check($code, $otp->getAttribute('code_hash'))) {
            return null;
        }

        $otp->update(['consumed_at' => now()]);

        return $ticket;
    }

    private function find(string $reference, string $phone): ?Ticket
    {
        return Ticket::where('reference', mb_strtoupper(trim($reference)))
            ->where('contact_phone', PhoneNumber::normalize($phone))
            ->first();
    }
}
