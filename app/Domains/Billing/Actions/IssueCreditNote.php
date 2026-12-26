<?php

namespace App\Domains\Billing\Actions;

use App\Domains\Billing\Models\CreditNote;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Domains\Tickets\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IssueCreditNote
{
    public function __construct(private NumberGenerator $numbers) {}

    public function handle(Invoice $invoice, int $amount, string $reason, User $actor): CreditNote
    {
        return DB::transaction(function () use ($invoice, $amount, $reason, $actor): CreditNote {
            // Verrou sur le dossier : la facture elle-même ne se verrouille pas en écriture.
            $invoice->ticket_id !== null
                ? Ticket::whereKey($invoice->ticket_id)->lockForUpdate()->firstOrFail()
                : Contract::whereKey($invoice->contract_id)->lockForUpdate()->firstOrFail();

            if ($amount > $invoice->total - (int) $invoice->creditNotes()->sum('amount')) {
                throw ValidationException::withMessages(['amount' => "L'avoir dépasse le montant restant de la facture."]);
            }

            return CreditNote::create([
                'reference' => $this->numbers->next('credit_note'), 'invoice_id' => $invoice->id,
                'issued_by_id' => $actor->id, 'amount' => $amount, 'reason' => $reason,
            ]);
        });
    }
}
