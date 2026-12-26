<?php

namespace App\Domains\OnlinePayments\Actions;

use App\Domains\Billing\Actions\RecordPayment;
use App\Domains\Billing\Enums\PaymentMethod;
use App\Domains\OnlinePayments\Gateways\PaymentGateway;
use App\Domains\OnlinePayments\Models\OnlinePayment;
use App\Domains\Tickets\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Rejouable sans effet : un paiement confirmé n'est enregistré qu'une fois. */
class ConfirmOnlinePayment
{
    public function __construct(private PaymentGateway $gateway, private RecordPayment $record) {}

    public function handle(string $reference): void
    {
        DB::transaction(function () use ($reference): void {
            $online = OnlinePayment::where('provider', $this->gateway->name())->where('provider_reference', $reference)
                ->lockForUpdate()->firstOrFail();

            if (in_array($online->status, ['paid', 'review'], true)) {
                return;
            }

            $state = $this->gateway->verify($online);

            if ($state['status'] !== 'paid') {
                $online->update(['status' => $state['status']]);

                return;
            }

            if ($state['amount'] !== $online->amount) {
                $online->update(['status' => 'review']);

                return;
            }

            try {
                $payment = $this->record->handle(
                    Ticket::whereKey($online->ticket_id)->firstOrFail(), null, $online->amount,
                    PaymentMethod::Online, $online->idempotency_key, $reference,
                );
            } catch (ValidationException) {
                // L'argent est reçu mais le dossier a changé (déjà réglé) : à traiter par un responsable.
                $online->update(['status' => 'review']);

                return;
            }

            $online->update(['status' => 'paid', 'payment_id' => $payment->id]);
        });
    }
}
