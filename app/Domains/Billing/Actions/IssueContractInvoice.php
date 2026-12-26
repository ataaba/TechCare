<?php

namespace App\Domains\Billing\Actions;

use App\Domains\Billing\Models\Invoice;
use App\Domains\Catalog\Models\Tax;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Customers\Models\Customer;
use App\Domains\Support\Money;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\NumberGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Facturation périodique d'un contrat, payable d'avance. */
class IssueContractInvoice
{
    public function __construct(private NumberGenerator $numbers) {}

    public function handle(Contract $contract, CarbonImmutable $periodStart): ?Invoice
    {
        return DB::transaction(function () use ($contract, $periodStart): ?Invoice {
            if ($contract->price <= 0 || Invoice::where('contract_id', $contract->id)->whereDate('period_start', $periodStart)->exists()) {
                return null;
            }

            $tenant = Tenant::whereKey($contract->tenant_id)->firstOrFail();
            $customer = Customer::whereKey($contract->customer_id)->firstOrFail();
            $rate = Tax::where('is_default', true)->where('is_active', true)->first()->rate_bps ?? 0;
            $amounts = Money::line(1000, $contract->price, 0, $rate);
            $end = $periodStart->addMonthsNoOverflow((int) $contract->billing_every_months)->subDay();

            $invoice = Invoice::create([
                'reference' => $this->numbers->next('invoice'),
                'contract_id' => $contract->id,
                'period_start' => $periodStart,
                'issued_by_id' => $contract->created_by_id,
                'issuer' => [...$tenant->issuer(), 'footer' => $tenant->setting('documents.invoice_footer')],
                'customer' => ['name' => $customer->getAttribute('name'), 'phone' => $customer->getAttribute('phone'), 'email' => $customer->getAttribute('email')],
                'subtotal' => $amounts['net'], 'tax_total' => $amounts['tax'], 'total' => $amounts['net'] + $amounts['tax'],
            ]);
            $invoice->lines()->create([
                'description' => "Contrat {$contract->reference} — du {$periodStart->format('d/m/Y')} au {$end->format('d/m/Y')}",
                'quantity_milli' => 1000, 'unit_price' => $contract->price, 'discount_bps' => 0, 'tax_rate_bps' => $rate,
                'net' => $amounts['net'], 'tax' => $amounts['tax'],
            ]);

            return $invoice;
        });
    }
}
