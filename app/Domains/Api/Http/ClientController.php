<?php

namespace App\Domains\Api\Http;

use App\Domains\Tickets\Http\ClientView;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    /** Ce que le client voit de son dossier : jamais de note interne. */
    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless($request->attributes->get('client_ticket') === $ticket->id, 404);

        return response()->json(['data' => ClientView::of($ticket)]);
    }
}
