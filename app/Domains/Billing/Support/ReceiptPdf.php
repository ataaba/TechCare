<?php

namespace App\Domains\Billing\Support;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Billing\Models\Payment;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Models\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class ReceiptPdf
{
    public static function stream(Payment $payment, Ticket $ticket): Response
    {
        $company = Tenant::findOrFail($ticket->tenant_id);
        $balance = app(Balance::class)->of($ticket->id);

        return Pdf::loadView('pdf.receipt', [
            'payment' => $payment, 'ticket' => $ticket, 'company' => $company, 'issuer' => $company->issuer(),
            'logo' => $company->logoDataUri(), 'footer' => $company->setting('documents.receipt_footer'),
            // Sans facture, il s'agit d'un acompte : aucun reste à annoncer.
            'due' => $balance['invoiced'] > 0 ? max(0, $balance['due']) : null,
        ])->stream("{$payment->reference}.pdf");
    }
}
