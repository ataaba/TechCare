<?php

namespace App\Domains\OnlinePayments\Http;

use App\Domains\Billing\Actions\Balance;
use App\Domains\OnlinePayments\Actions\ConfirmOnlinePayment;
use App\Domains\OnlinePayments\Gateways\PaymentGateway;
use App\Domains\OnlinePayments\Models\OnlinePayment;
use App\Domains\Tickets\Http\ClientSession;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class OnlinePaymentController extends Controller
{
    /** Le client règle le solde facturé ; le montant n'est jamais choisi par le navigateur. */
    public function start(Request $request, Ticket $ticket, Balance $balance, PaymentGateway $gateway): Response
    {
        ClientSession::ensure($request, $ticket);
        $tenant = $request->attributes->get('tenant');
        abort_unless((bool) $tenant->setting('online_payment', false), 404);

        $due = $balance->of($ticket->id)['due'];
        abort_if($due <= 0, 409, 'Aucun solde à régler.');

        $checkout = $gateway->checkout($due, "{$tenant->name} — {$ticket->reference}",
            route('client.tickets.show', ['tenant' => $tenant->slug, 'ticket' => $ticket->id]));
        OnlinePayment::create([
            'ticket_id' => $ticket->id, 'amount' => $due, 'provider' => $gateway->name(),
            'provider_reference' => $checkout['reference'], 'idempotency_key' => (string) Str::uuid(),
        ]);

        return Inertia::location($checkout['url']);
    }

    /** Notification du prestataire : signature vérifiée, puis état confirmé auprès de lui. */
    public function webhook(Request $request, PaymentGateway $gateway, ConfirmOnlinePayment $confirm): JsonResponse
    {
        $reference = $gateway->referenceFromWebhook($request);
        abort_if($reference === null, 401);
        $confirm->handle($reference);

        return response()->json(['received' => true]);
    }
}
