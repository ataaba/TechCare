<?php

namespace App\Domains\Billing\Support;

use App\Domains\Billing\Actions\Balance;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Support\Money;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Models\Ticket;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/** Même document pour le personnel et pour le client. */
class InvoicePdf
{
    public static function stream(Invoice $invoice, Ticket $ticket): Response
    {
        $tenant = Tenant::findOrFail($ticket->tenant_id);
        $credits = $invoice->creditNotes()->orderBy('id')->get();
        $notes = ['Émise le '.$tenant->localTime($invoice->created_at, 'd/m/Y')];

        foreach ($credits as $credit) {
            $notes[] = "Avoir {$credit->reference} : −".Money::format($credit->amount);
        }

        // Situation du dossier à l'impression ; une facture entièrement annulée n'en a plus.
        if ((int) $credits->sum('amount') < $invoice->total) {
            $balance = app(Balance::class)->of($ticket->id);
            $notes[] = 'Déjà réglé : '.Money::format($balance['paid']).' — Reste à payer : '.Money::format(max(0, $balance['due']));
        } else {
            $notes[] = 'Facture annulée par avoir.';
        }

        return Pdf::loadView('pdf.document', [
            'issuer' => $invoice->issuer,
            'logo' => $tenant->logoDataUri(),
            'title' => "Facture {$invoice->reference}",
            'ticket' => $ticket,
            // Le client tel qu'il était à l'émission.
            'client' => $invoice->customer,
            'lines' => $invoice->lines,
            'subtotal' => $invoice->subtotal, 'tax' => $invoice->tax_total, 'total' => $invoice->total,
            'notes' => array_filter([...$notes, $invoice->issuer['footer']]),
        ])->stream("{$invoice->reference}.pdf");
    }
}
