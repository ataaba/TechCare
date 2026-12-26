<?php

namespace App\Domains\Crm\Actions;

use App\Domains\Billing\Models\Payment;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Crm\Models\Commission;
use App\Domains\Customers\Models\Customer;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Domains\Tickets\Models\Ticket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Commission du mois sur les encaissements des clients apportés, remboursements déduits.
 * Aucun taux imposé : il vient du réglage de l'entreprise. Recalculable tant que rien n'est validé.
 */
class ComputeCommissions
{
    public function __construct(private TenantContext $context) {}

    public function handle(string $month): int
    {
        $tenant = Tenant::whereKey($this->context->requireId())->firstOrFail();
        $rate = (int) $tenant->setting('commission_rate_bps', 0);

        if ($rate === 0) {
            throw ValidationException::withMessages(['month' => 'Définissez d’abord le taux de commission dans les réglages.']);
        }

        $start = CarbonImmutable::parse("{$month}-01", $tenant->timezone)->startOfDay();
        $period = [$start->utc(), $start->endOfMonth()->utc()];

        return DB::transaction(function () use ($tenant, $month, $period, $rate): int {
            // Deux calculs simultanés du même mois passent l'un après l'autre.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["commissions|{$tenant->id}|{$month}"]);
            $count = 0;

            $owners = Customer::whereNotNull('sales_owner_id')->get(['id', 'sales_owner_id'])->groupBy('sales_owner_id');

            foreach ($owners as $userId => $customers) {
                $ids = $customers->pluck('id');
                $base = (int) Payment::whereBetween('created_at', $period)->where(fn ($q) => $q
                    ->whereIn('ticket_id', Ticket::whereIn('customer_id', $ids)->select('id'))
                    ->orWhereIn('contract_id', Contract::whereIn('customer_id', $ids)->select('id')))->sum('amount');

                $commission = Commission::where('user_id', $userId)->where('month', $month)->first();

                if (($commission && $commission->status !== 'draft') || (! $commission && $base === 0)) {
                    continue;
                }

                $values = ['base' => $base, 'rate_bps' => $rate, 'amount' => (int) round(max(0, $base) * $rate / 10000)];
                $commission ? $commission->update($values) : Commission::create([...$values, 'user_id' => $userId, 'month' => $month]);
                $count++;
            }

            return $count;
        });
    }
}
