<?php

namespace App\Domains\Billing\Support;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Support\Money;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Models\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/** Même document pour le personnel et pour le client. */
class InvoicePdf
{
    public static function stream(Invoice $invoice, Ticket|Contract $subject): Response
    {
        $tenant = Tenant::findOrFail($invoice->tenant_id);
        $credits = $invoice->creditNotes()->orderBy('id')->get();
        $notes = ['Émise le '.$tenant->localTime($invoice->created_at, 'd/m/Y')];

        foreach ($credits as $credit) {
            $notes[] = "Avoir {$credit->reference} : −".Money::format($credit->amount);
        }

        // Situation du dossier à l'impression ; une facture entièrement annulée n'en a plus.
        if ((int) $credits->sum('amount') < $invoice->total) {
            $balance = $subject instanceof Ticket ? app(Balance::class)->of($subject->id) : app(Balance::class)->ofContract($subject->id);
            $notes[] = 'Déjà réglé : '.Money::format($balance['paid']).' — Reste à payer : '.Money::format(max(0, $balance['due']));
        } else {
            $notes[] = 'Facture annulée par avoir.';
        }

        return Pdf::loadView('pdf.document', [
            'issuer' => $invoice->issuer,
            'logo' => $tenant->logoDataUri(),
            'title' => "Facture {$invoice->reference}",
            'ticket' => $subject instanceof Ticket ? $subject : null,
            'contract' => $subject instanceof Contract ? $subject->reference : null,
            // Le client tel qu'il était à l'émission.
            'client' => $invoice->customer,
            'lines' => $invoice->lines,
            'subtotal' => $invoice->subtotal, 'tax' => $invoice->tax_total, 'total' => $invoice->total,
            'notes' => array_filter([...$notes, $invoice->issuer['footer']]),
        ])->stream("{$invoice->reference}.pdf");
    }
}
