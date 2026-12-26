<?php

namespace App\Domains\Messaging\Gateways;

use Illuminate\Support\Facades\Log;

/** Développement : rien n'est envoyé, le message est écrit dans le journal. */
class LogMessageGateway implements MessageGateway
{
    public function send(string $channel, string $phone, string $text): void
    {
        Log::info("Message {$channel} vers {$phone} : {$text}");
    }
}
