<?php

namespace App\Domains\Platform\Actions;

use App\Domains\Platform\Models\SaasInvoice;
use App\Domains\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;

/** Solde une facture d'abonnement, prolonge l'entreprise et lève la suspension pour impayé. */
class SettleSaasInvoice
{
    /** Faux si la facture n'était plus à régler. */
    public function handle(string $invoiceId, string $method, ?string $externalReference): bool
    {
        return DB::transaction(function () use ($invoiceId, $method, $externalReference): bool {
            $invoice = SaasInvoice::whereKey($invoiceId)->lockForUpdate()->firstOrFail();

            if ($invoice->status !== 'due') {
                return false;
            }

            $invoice->update(['status' => 'paid', 'paid_at' => now(), 'method' => $method, 'external_reference' => $externalReference]);

            $tenant = Tenant::whereKey($invoice->tenant_id)->lockForUpdate()->firstOrFail();
            $until = max((string) $tenant->getAttribute('paid_until'), $invoice->period_end->toDateString());
            $overdue = SaasInvoice::where('tenant_id', $tenant->id)->where('status', 'due')->where('period_start', '<', now()->toDateString())->exists();
            $lift = ! $overdue && $tenant->getAttribute('suspension_reason') === RunSubscription::UNPAID;

            $tenant->forceFill(['paid_until' => $until, ...($lift ? ['suspended_at' => null, 'suspension_reason' => null] : [])])->save();

            return true;
        });
    }
}
