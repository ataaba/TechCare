<?php

namespace App\Domains\Billing\Support;

use App\Domains\Billing\Models\CreditNote;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Tenancy\Models\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class CreditNotePdf
{
    public static function stream(CreditNote $credit, Invoice $invoice): Response
    {
        $tenant = Tenant::whereKey($invoice->getAttribute('tenant_id'))->firstOrFail();

        return Pdf::loadView('pdf.credit-note', [
            'credit' => $credit, 'invoice' => $invoice, 'tenant' => $tenant,
            // Mêmes mentions d'émetteur que la facture corrigée.
            'issuer' => $invoice->issuer, 'logo' => $tenant->logoDataUri(),
        ])->stream("{$credit->reference}.pdf");
    }
}
