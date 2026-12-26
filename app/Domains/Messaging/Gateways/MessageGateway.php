<?php

namespace App\Domains\Messaging\Gateways;

/** Fournisseur de SMS et WhatsApp. Une implémentation par prestataire. */
interface MessageGateway
{
    /** @param  'sms'|'whatsapp'  $channel */
    public function send(string $channel, string $phone, string $text): void;
}
