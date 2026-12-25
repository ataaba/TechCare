<?php

namespace App\Domains\Billing\Actions;

use App\Domains\Billing\Models\CreditNote;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;

/** Solde d'un dossier = factures − avoirs − encaissements nets. Jamais stocké, toujours recalculé. */
class Balance
{
    /** @return array{invoiced: int, credited: int, paid: int, due: int} */
    public function of(string $ticketId): array
    {
        $invoices = Invoice::where('ticket_id', $ticketId);
        $invoiced = (int) (clone $invoices)->sum('total');
        $credited = (int) CreditNote::whereIn('invoice_id', (clone $invoices)->select('id'))->sum('amount');
        $paid = (int) Payment::where('ticket_id', $ticketId)->sum('amount');

        return ['invoiced' => $invoiced, 'credited' => $credited, 'paid' => $paid, 'due' => $invoiced - $credited - $paid];
    }
}
