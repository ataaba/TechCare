<?php

namespace App\Domains\Billing\Support;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Billing\Models\Payment;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Customers\Models\Customer;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Models\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class ReceiptPdf
{
    public static function stream(Payment $payment, Ticket|Contract $subject): Response
    {
        $company = Tenant::findOrFail($payment->tenant_id);
        $balance = $subject instanceof Ticket ? app(Balance::class)->of($subject->id) : app(Balance::class)->ofContract($subject->id);
        $client = $subject instanceof Ticket ? $subject->contact_name
            : Customer::whereKey($subject->customer_id)->firstOrFail()->getAttribute('name');

        return Pdf::loadView('pdf.receipt', [
            'payment' => $payment, 'client' => $client,
            'subject' => ($subject instanceof Ticket ? 'Dossier : ' : 'Contrat : ').$subject->reference, 'company' => $company, 'issuer' => $company->issuer(),
            'logo' => $company->logoDataUri(), 'footer' => $company->setting('documents.receipt_footer'),
            // Sans facture, il s'agit d'un acompte : aucun reste à annoncer.
            'due' => $balance['invoiced'] > 0 ? max(0, $balance['due']) : null,
        ])->stream("{$payment->reference}.pdf");
    }
}
