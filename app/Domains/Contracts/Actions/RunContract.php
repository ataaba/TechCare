<?php

namespace App\Domains\Contracts\Actions;

use App\Domains\Billing\Actions\IssueContractInvoice;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Customers\Models\Customer;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tickets\Actions\CreateRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Échéances d'un contrat : renouvellement, facture de la période, visites préventives. */
class RunContract
{
    /** Les visites sont créées à l'avance pour pouvoir être planifiées. */
    private const LEAD_DAYS = 14;

    public function __construct(private CreateRequest $requests, private IssueContractInvoice $invoices) {}

    public function handle(Contract $contract): void
    {
        DB::transaction(function () use ($contract): void {
            $contract = Contract::whereKey($contract->id)->lockForUpdate()->firstOrFail();

            if ($contract->status !== 'active') {
                return;
            }

            $today = CarbonImmutable::parse(now(Tenant::whereKey($contract->tenant_id)->firstOrFail()->timezone)->toDateString());

            while ($contract->auto_renew && $contract->ends_on < $today) {
                $contract->update(['ends_on' => $contract->ends_on->addDay()->addMonthsNoOverflow($contract->duration_months)->subDay()]);
            }

            // Une panne du planificateur se rattrape : chaque échéance passée est traitée.
            while ($contract->next_billing_on && $contract->next_billing_on <= $today && $contract->next_billing_on <= $contract->ends_on) {
                $this->invoices->handle($contract, $contract->next_billing_on);
                $contract->update(['next_billing_on' => $contract->next_billing_on->addMonthsNoOverflow((int) $contract->billing_every_months)]);
            }

            while ($contract->next_visit_on && $contract->next_visit_on <= $today->addDays(self::LEAD_DAYS) && $contract->next_visit_on <= $contract->ends_on) {
                $this->visit($contract, $contract->next_visit_on);
                $contract->update(['next_visit_on' => $contract->next_visit_on->addMonthsNoOverflow((int) $contract->visit_every_months)]);
            }
        });
    }

    /** Un dossier par site, ou un seul sans site. */
    private function visit(Contract $contract, CarbonImmutable $date): void
    {
        $customer = Customer::whereKey($contract->customer_id)->firstOrFail();
        $sites = $contract->sites()->get();

        foreach ($sites->isEmpty() ? [null] : $sites->all() as $site) {
            $ticket = $this->requests->handle([
                'customer_type' => 'company',
                'name' => $customer->getAttribute('name'),
                'contact_name' => $customer->getAttribute('contact_name') ?: $customer->getAttribute('name'),
                'phone' => $customer->getAttribute('phone'),
                'email' => $customer->getAttribute('email'),
                'category_id' => $contract->category_id,
                'agency_id' => $contract->agency_id,
                'service_mode' => 'site',
                'address' => $site->address ?? $customer->getAttribute('address'),
                'description' => "Visite préventive du contrat {$contract->reference} prévue le {$date->format('d/m/Y')}"
                    .($site ? " — site {$site->name}" : '').'.',
                // Identifiant stable : la même visite n'est jamais créée deux fois.
                'submission_id' => Uuid::uuid5(Uuid::NAMESPACE_OID, "{$contract->id}|{$date->toDateString()}|".($site->id ?? ''))->toString(),
            ]);
            $ticket->forceFill(['channel' => 'contrat', 'contract_id' => $contract->id])->save();
        }
    }
}
