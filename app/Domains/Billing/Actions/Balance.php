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
        return $this->sum('ticket_id', $ticketId);
    }

    /** @return array{invoiced: int, credited: int, paid: int, due: int} */
    public function ofContract(string $contractId): array
    {
        return $this->sum('contract_id', $contractId);
    }

    /** @return array{invoiced: int, credited: int, paid: int, due: int} */
    private function sum(string $column, string $id): array
    {
        $invoices = Invoice::where($column, $id);
        $invoiced = (int) (clone $invoices)->sum('total');
        $credited = (int) CreditNote::whereIn('invoice_id', (clone $invoices)->select('id'))->sum('amount');
        $paid = (int) Payment::where($column, $id)->sum('amount');

        return ['invoiced' => $invoiced, 'credited' => $credited, 'paid' => $paid, 'due' => $invoiced - $credited - $paid];
    }
}
