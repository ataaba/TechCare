<?php

namespace App\Domains\Tickets\Actions;

use App\Domains\Quotes\Models\Quote;
use App\Domains\Tickets\Models\Ticket;

/** Travaux couverts : un devis accepté et aucun avenant en attente de réponse. */
class WorkAuthorization
{
    public function isGranted(Ticket $ticket): bool
    {
        $quote = Quote::where('ticket_id', $ticket->id)->first();

        return $quote !== null
            && $quote->versions()->where('status', 'accepted')->exists()
            && ! $quote->versions()->where('status', 'sent')->exists();
    }
}
