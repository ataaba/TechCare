<?php

namespace App\Domains\Api;

use App\Domains\Tickets\Models\Ticket;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** Équivalent, pour l'API, de l'accès client sans compte : un dossier, deux heures. */
class ClientToken
{
    public const PREFIX = 'ct_';

    public static function issue(Ticket $ticket): string
    {
        return self::PREFIX.Crypt::encrypt(['tenant' => $ticket->tenant_id, 'ticket' => $ticket->id, 'expires' => now()->addHours(2)->getTimestamp()]);
    }

    /** @return array{tenant: string, ticket: string}|null */
    public static function read(string $token): ?array
    {
        try {
            $data = Crypt::decrypt(substr($token, strlen(self::PREFIX)));
        } catch (DecryptException) {
            return null;
        }

        return is_array($data) && ($data['expires'] ?? 0) > now()->getTimestamp()
            ? ['tenant' => (string) $data['tenant'], 'ticket' => (string) $data['ticket']]
            : null;
    }
}
