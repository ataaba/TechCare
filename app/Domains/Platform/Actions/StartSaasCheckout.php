<?php

namespace App\Domains\Platform\Actions;

use App\Domains\OnlinePayments\Gateways\DexPay;
use App\Domains\Platform\Models\SaasCheckout;
use App\Domains\Platform\Models\SaasInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StartSaasCheckout
{
    public function __construct(private DexPay $dexpay, private ConfirmSaasCheckout $confirm) {}

    /** Adresse de paiement, ou null si la facture vient d'être réglée. */
    public function handle(SaasInvoice $invoice, string $tenantName): ?string
    {
        // Un paiement précédent a pu aboutir sans que la notification soit arrivée.
        foreach (SaasCheckout::where('saas_invoice_id', $invoice->id)->where('status', 'pending')->get() as $previous) {
            $this->confirm->handle($previous);
        }

        return DB::transaction(function () use ($invoice, $tenantName): ?string {
            // Verrou : un double clic n'ouvre pas deux pages de paiement.
            $locked = SaasInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'due') {
                return null;
            }

            $open = SaasCheckout::where('saas_invoice_id', $locked->id)->where('status', 'pending')
                ->where('amount', $locked->amount)->where('expires_at', '>', now()->addMinutes(10))->latest()->first();

            if ($open !== null) {
                return $open->payment_url;
            }

            $reference = $locked->reference.'-'.Str::upper(Str::random(8));
            $expires = now()->addDay();
            $url = $this->dexpay->createSession(
                $reference, "Abonnement {$locked->reference} — {$tenantName}", $locked->amount,
                $this->callback(route('subscription.return', ['reference' => $reference], false)),
                $this->callback(route('api.webhooks.dexpay', absolute: false)), $expires->toIso8601String(),
            );
            SaasCheckout::create([
                'saas_invoice_id' => $locked->id, 'reference' => $reference, 'amount' => $locked->amount,
                'payment_url' => $url, 'expires_at' => $expires,
            ]);

            return $url;
        });
    }

    private function callback(string $path): string
    {
        $base = (string) config('techcare.dexpay.callback_url');

        return $base === '' ? url($path) : rtrim($base, '/').$path;
    }
}
