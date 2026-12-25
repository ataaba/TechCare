<?php

namespace App\Domains\Tickets\Http;

use App\Domains\Tickets\Models\Ticket;
use Illuminate\Http\Request;

/** Accès client sans compte, accordé dossier par dossier. */
class ClientSession
{
    public static function grant(Request $request, Ticket $ticket): void
    {
        $request->session()->put("client_tickets.{$ticket->id}", now()->addHours(2)->getTimestamp());
    }

    public static function ensure(Request $request, Ticket $ticket): void
    {
        abort_unless((int) $request->session()->get("client_tickets.{$ticket->id}", 0) > now()->getTimestamp(), 404);
    }
}
