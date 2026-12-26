<?php

namespace App\Domains\Api\Http;

use App\Domains\Identity\Enums\Permission;
use App\Domains\Quotes\Actions\DecideQuote;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Quotes\Models\QuoteVersion;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** L'identifiant est celui de la version envoyée : on accepte exactement ce qu'on a lu. */
class QuoteController extends Controller
{
    public function accept(Request $request, QuoteVersion $version, DecideQuote $decide): JsonResponse
    {
        return $this->decide($request, $version, $decide, true);
    }

    public function refuse(Request $request, QuoteVersion $version, DecideQuote $decide): JsonResponse
    {
        return $this->decide($request, $version, $decide, false);
    }

    private function decide(Request $request, QuoteVersion $version, DecideQuote $decide, bool $accept): JsonResponse
    {
        $ticket = Ticket::whereKey(Quote::whereKey($version->quote_id)->value('ticket_id'))->firstOrFail();
        $client = $request->attributes->get('client_ticket');
        $signature = null;

        if ($client !== null) {
            abort_unless($client === $ticket->id, 404);
        } else {
            Gate::authorize('view', $ticket);
            abort_unless($request->user()->can(Permission::CreateQuotes->value), 403);
            // À l'accueil, la signature du client est obligatoire pour accepter.
            $signature = $request->validate(['signature' => [$accept ? 'required' : 'nullable', 'string']])['signature'] ?? null;
        }

        $decide->handle($version, $accept, $client === null ? $request->user() : null, $signature);

        return response()->json(['data' => ['id' => $version->id, 'status' => $version->refresh()->status]]);
    }
}
