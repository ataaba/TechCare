<?php

namespace App\Domains\Tickets\Http;

use App\Domains\Billing\Models\CreditNote;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Billing\Support\CreditNotePdf;
use App\Domains\Billing\Support\InvoicePdf;
use App\Domains\Billing\Support\ReceiptPdf;
use App\Domains\Tickets\Actions\ClientOtp;
use App\Domains\Tickets\Models\Ticket;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    /** Lien signé reçu par e-mail. */
    public function access(Request $request, Ticket $ticket): RedirectResponse
    {
        ClientSession::grant($request, $ticket);

        return to_route('client.tickets.show', ['tenant' => $this->slug($request), 'ticket' => $ticket->id]);
    }

    public function lookup(Request $request): Response
    {
        return Inertia::render('client/lookup', [
            'company' => $request->attributes->get('tenant')->only(['name', 'slug']),
            'status' => $request->session()->get('status'),
            'reference' => $request->string('ref')->limit(30, '')->toString(),
        ]);
    }

    public function requestCode(Request $request, ClientOtp $otp): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:30'], 'phone' => ['required', 'string', 'max:25']]);
        $otp->request($data['reference'], $data['phone']);

        // Même réponse que le dossier existe ou non.
        return back()->with('status', 'Si ces informations correspondent à un dossier, un code vient de vous être envoyé.');
    }

    public function verifyCode(Request $request, ClientOtp $otp): RedirectResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:30'], 'phone' => ['required', 'string', 'max:25'], 'code' => ['required', 'digits:6'],
        ]);

        $ticket = $otp->verify($data['reference'], $data['phone'], $data['code'])
            ?? throw ValidationException::withMessages(['code' => 'Code incorrect ou expiré.']);

        ClientSession::grant($request, $ticket);

        return to_route('client.tickets.show', ['tenant' => $this->slug($request), 'ticket' => $ticket->id]);
    }

    public function show(Request $request, Ticket $ticket): Response
    {
        ClientSession::ensure($request, $ticket);

        return Inertia::render('client/ticket', [
            'company' => $request->attributes->get('tenant')->only(['name', 'slug', 'phone']),
            'ticket' => ClientView::of($ticket),
            'onlinePayment' => (bool) $request->attributes->get('tenant')->setting('online_payment', false),
        ]);
    }

    public function message(Request $request, Ticket $ticket): RedirectResponse
    {
        ClientSession::ensure($request, $ticket);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $ticket->messages()->create([...$data, 'is_internal' => false]);

        return back();
    }

    public function invoice(Request $request, Ticket $ticket, Invoice $invoice): HttpResponse
    {
        ClientSession::ensure($request, $ticket);
        abort_unless($invoice->ticket_id === $ticket->id, 404);

        return InvoicePdf::stream($invoice, $ticket);
    }

    public function creditNote(Request $request, Ticket $ticket, CreditNote $creditNote): HttpResponse
    {
        ClientSession::ensure($request, $ticket);
        $invoice = Invoice::whereKey($creditNote->getAttribute('invoice_id'))->firstOrFail();
        abort_unless($invoice->ticket_id === $ticket->id, 404);

        return CreditNotePdf::stream($creditNote, $invoice);
    }

    public function receipt(Request $request, Ticket $ticket, Payment $payment): HttpResponse
    {
        ClientSession::ensure($request, $ticket);
        abort_unless($payment->ticket_id === $ticket->id, 404);

        return ReceiptPdf::stream($payment, $ticket);
    }

    private function slug(Request $request): string
    {
        return $request->attributes->get('tenant')->slug;
    }
}
