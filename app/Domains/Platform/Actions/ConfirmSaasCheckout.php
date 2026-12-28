<?php

namespace App\Domains\Platform\Actions;

use App\Domains\OnlinePayments\Gateways\DexPay;
use App\Domains\Platform\Models\SaasCheckout;
use Illuminate\Support\Facades\DB;

/** Demande à DexPay où en est le paiement. Rejouable : une facture n'est soldée qu'une fois. */
class ConfirmSaasCheckout
{
    public function __construct(private DexPay $dexpay, private SettleSaasInvoice $settle) {}

    public function handle(SaasCheckout $checkout): void
    {
        if (in_array($checkout->status, ['paid', 'review', 'resolved'], true)) {
            return;
        }

        // Hors transaction : aucun verrou n'est tenu pendant l'appel réseau.
        $state = $this->dexpay->session($checkout->reference);

        DB::transaction(function () use ($checkout, $state): void {
            $locked = SaasCheckout::whereKey($checkout->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, ['paid', 'review', 'resolved'], true)) {
                return;
            }

            if ($state['status'] !== 'paid') {
                $locked->update(['status' => $state['status']]);

                return;
            }

            // Montant différent, ou facture déjà réglée (double paiement) : à contrôler par la plateforme.
            $settled = $state['amount'] === $locked->amount
                && $this->settle->handle($locked->saas_invoice_id, 'dexpay', $locked->reference);

            $locked->update(['status' => $settled ? 'paid' : 'review']);
        });
    }
}
