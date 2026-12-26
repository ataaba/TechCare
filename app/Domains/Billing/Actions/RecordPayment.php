<?php

namespace App\Domains\Billing\Actions;

use App\Domains\Billing\Enums\PaymentMethod;
use App\Domains\Billing\Models\CashSession;
use App\Domains\Billing\Models\Payment;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Quotes\Models\Quote;
use App\Domains\Support\Money;
use App\Domains\Tenancy\Support\NumberGenerator;
use App\Domains\Tickets\Enums\TicketStatus;
use App\Domains\Tickets\Models\Ticket;
use App\Domains\Tickets\Notifications\TicketNotifier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** FIN-03 : acompte, solde ou remboursement saisi à la main. */
class RecordPayment
{
    public function __construct(private NumberGenerator $numbers, private Balance $balance, private TicketNotifier $notifier) {}

    /** @param  int  $amount  positif ; le signe est déduit de $refund */
    public function handle(
        Ticket|Contract $subject, ?User $actor, int $amount, PaymentMethod $method, string $idempotencyKey,
        ?string $externalReference = null, bool $refund = false, ?string $note = null,
    ): Payment {
        return DB::transaction(function () use ($subject, $actor, $amount, $method, $idempotencyKey, $externalReference, $refund, $note): Payment {
            $ticket = $subject instanceof Ticket ? $subject : null;
            $column = $ticket ? 'ticket_id' : 'contract_id';
            $locked = $subject->newQuery()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();

            // Double clic ou renvoi réseau : le même paiement, pas un second.
            if ($existing = Payment::where('idempotency_key', $idempotencyKey)->first()) {
                if ($existing->getAttribute($column) !== $subject->getKey() || $existing->amount !== ($refund ? -$amount : $amount)) {
                    $this->fail('Clé déjà utilisée pour un autre paiement.', 'idempotency_key');
                }

                return $existing;
            }

            if ($externalReference !== null && Payment::where('method', $method->value)->where('external_reference', $externalReference)->exists()) {
                $this->fail('Cette référence de transaction est déjà enregistrée.', 'external_reference');
            }

            $balance = $ticket ? $this->balance->of($ticket->id) : $this->balance->ofContract((string) $subject->getKey());

            if (! $refund && $balance['invoiced'] === 0 && $locked instanceof Ticket && $locked->status === TicketStatus::Cancelled) {
                $this->fail('Dossier annulé : facturez d’abord les frais dus.');
            }

            $owed = $balance['invoiced'] - $balance['credited'];

            if ($refund) {
                // Avec facture, seul le trop-perçu se rembourse (donc après un avoir).
                $refundable = $balance['invoiced'] > 0 ? $balance['paid'] - $owed : $balance['paid'];

                if ($amount > $refundable) {
                    $this->fail('Le remboursement dépasse le trop-perçu.');
                }
            } else {
                // Un contrat se règle sur facture ; un dossier peut aussi recevoir un acompte.
                $limit = $balance['invoiced'] > 0 || $ticket === null ? $balance['due'] : $this->depositLimit($ticket, $balance['paid']);

                if ($limit !== null && $amount > $limit) {
                    $this->fail('Le montant dépasse le reste à payer.');
                }
            }

            $session = $actor ? CashSession::where('user_id', $actor->id)->whereNull('closed_at')->lockForUpdate()->first() : null;

            if ($method === PaymentMethod::Cash && $session === null) {
                $this->fail("Ouvrez votre caisse avant d'encaisser des espèces.", 'method');
            }

            if ($refund && $method === PaymentMethod::Cash) {
                $inDrawer = $session->opening_float
                    + (int) Payment::where('cash_session_id', $session->id)->where('method', $method->value)->sum('amount');

                if ($amount > $inDrawer) {
                    $this->fail('La caisse ne contient pas assez d’espèces pour ce remboursement.');
                }
            }

            $payment = Payment::create([
                'reference' => $this->numbers->next('payment'), $column => $subject->getKey(), 'recorded_by_id' => $actor?->id,
                'cash_session_id' => $session?->id, 'amount' => $refund ? -$amount : $amount, 'method' => $method->value,
                'external_reference' => $externalReference, 'note' => $note, 'idempotency_key' => $idempotencyKey,
            ]);

            if (! $refund && $ticket !== null) {
                $this->notifier->send($ticket, 'receipt', "Reçu {$payment->reference} : ".Money::format($amount).'.');
            }

            return $payment;
        });
    }

    /** Un acompte ne dépasse pas le devis accepté. Sans devis, pas de plafond connu. */
    private function depositLimit(Ticket $ticket, int $paid): ?int
    {
        $version = Quote::where('ticket_id', $ticket->id)->first()?->versions()->where('status', 'accepted')->first();

        return $version === null ? null : $version->total - $paid;
    }

    private function fail(string $message, string $field = 'amount'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
