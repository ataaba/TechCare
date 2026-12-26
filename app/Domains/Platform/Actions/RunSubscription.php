<?php

namespace App\Domains\Platform\Actions;

use App\Domains\Identity\Enums\Role;
use App\Domains\Platform\Models\Plan;
use App\Domains\Platform\Models\SaasInvoice;
use App\Domains\Platform\Notifications\SubscriptionNotification;
use App\Domains\Support\Money;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Facture la période suivante, relance, puis suspend après le délai de grâce. */
class RunSubscription
{
    private const ISSUE_DAYS_BEFORE = 7;

    private const GRACE_DAYS = 10;

    public const UNPAID = 'impayé';

    public function __construct(private TenantContext $context) {}

    public function handle(Tenant $tenant): void
    {
        $this->context->run($tenant->id, function () use ($tenant): void {
            DB::transaction(function () use ($tenant): void {
                $tenant = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
                $plan = Plan::whereKey($tenant->getAttribute('plan_id'))->first();

                if ($plan === null || $plan->monthly_price === 0) {
                    return;
                }

                $today = CarbonImmutable::parse(now($tenant->timezone)->toDateString());
                $this->issue($tenant, $plan, $today);

                $admins = User::forCurrentTenant()->where('is_active', true)->role(Role::Admin->value)->get();

                foreach (SaasInvoice::where('tenant_id', $tenant->id)->where('status', 'due')->where('period_start', '<=', $today)->get() as $invoice) {
                    if ($invoice->getAttribute('reminded_at') === null) {
                        Notification::send($admins, new SubscriptionNotification(
                            "Abonnement à régler : {$invoice->reference}", 'Montant : '.Money::format($invoice->amount).'.',
                        ));
                        $invoice->update(['reminded_at' => now()]);
                    }

                    if ($tenant->getAttribute('suspended_at') === null && $invoice->period_start->addDays(self::GRACE_DAYS) < $today) {
                        $tenant->forceFill(['suspended_at' => now(), 'suspension_reason' => self::UNPAID])->save();
                        Notification::send($admins, new SubscriptionNotification(
                            'Votre abonnement est suspendu', 'Vos données restent consultables et exportables. Réglez la facture pour reprendre la saisie.',
                        ));
                    }
                }
            });
        });
    }

    private function issue(Tenant $tenant, Plan $plan, CarbonImmutable $today): void
    {
        $start = match (true) {
            $tenant->getAttribute('paid_until') !== null => CarbonImmutable::parse($tenant->getAttribute('paid_until'))->addDay(),
            $tenant->getAttribute('trial_ends_at') !== null => CarbonImmutable::parse($tenant->getAttribute('trial_ends_at'))->startOfDay(),
            default => $today,
        };

        if ($start->subDays(self::ISSUE_DAYS_BEFORE) > $today || SaasInvoice::where('tenant_id', $tenant->id)->where('period_start', $start)->exists()) {
            return;
        }

        $number = DB::selectOne("select nextval('saas_invoice_numbers') as value")->value;

        SaasInvoice::create([
            'tenant_id' => $tenant->id, 'reference' => sprintf('AB-%d-%05d', $today->year, $number), 'plan_code' => $plan->code,
            'amount' => $plan->monthly_price, 'period_start' => $start, 'period_end' => $start->addMonthNoOverflow()->subDay(),
        ]);
    }
}
