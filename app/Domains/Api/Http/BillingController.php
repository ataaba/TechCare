<?php

namespace App\Domains\Api\Http;

use App\Domains\Billing\Actions\IssueInvoice;
use App\Domains\Billing\Actions\RecordPayment;
use App\Domains\Billing\Enums\PaymentMethod;
use App\Domains\Billing\Http\BillingRules;
use App\Domains\Identity\Enums\Permission;
use App\Domains\Tenancy\Support\TenantRule;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BillingController extends Controller
{
    public function invoice(Request $request, IssueInvoice $issue): JsonResponse
    {
        $data = $request->validate(['ticket_id' => ['required', TenantRule::exists('tickets')], ...BillingRules::invoice()]);
        $ticket = $this->ticket($request, $data['ticket_id'], Permission::IssueInvoices);

        $invoice = $issue->handle($ticket, $request->user(), BillingRules::lines($data['lines'] ?? []));

        return response()->json(['data' => $invoice->only(['id', 'reference', 'ticket_id', 'subtotal', 'tax_total', 'total'])], 201);
    }

    /** La clé d'idempotence (champ ou en-tête « Idempotency-Key ») rend un renvoi sans effet. */
    public function payment(Request $request, RecordPayment $record): JsonResponse
    {
        $request->mergeIfMissing(['idempotency_key' => $request->header('Idempotency-Key')]);
        $refund = $request->boolean('refund');
        $data = $request->validate(['ticket_id' => ['required', TenantRule::exists('tickets')], ...BillingRules::payment($refund)]);
        $ticket = $this->ticket($request, $data['ticket_id'], $refund ? Permission::RefundPayments : Permission::RecordPayments);

        $payment = $record->handle(
            $ticket, $request->user(), (int) $data['amount'], PaymentMethod::from($data['method']),
            $data['idempotency_key'], $data['external_reference'] ?? null, $refund, $data['note'] ?? null,
        );

        return response()->json(
            ['data' => $payment->only(['id', 'reference', 'ticket_id', 'amount', 'method', 'external_reference'])],
            $payment->wasRecentlyCreated ? 201 : 200,
        );
    }

    private function ticket(Request $request, string $id, Permission $permission): Ticket
    {
        $ticket = Ticket::whereKey($id)->firstOrFail();
        Gate::authorize('view', $ticket);
        abort_unless($request->user()->can($permission->value), 403);

        return $ticket;
    }
}
