<?php

namespace App\Domains\Platform\Console;

use App\Domains\OnlinePayments\Gateways\DexPay;
use App\Domains\Platform\Actions\ConfirmSaasCheckout;
use App\Domains\Platform\Models\SaasCheckout;
use Illuminate\Console\Command;
use Throwable;

class VerifySaasCheckoutsCommand extends Command
{
    protected $signature = 'saas:verify';

    protected $description = 'Redemande à DexPay l’état des paiements d’abonnement en attente';

    public function handle(DexPay $dexpay, ConfirmSaasCheckout $confirm): int
    {
        if (! $dexpay->configured()) {
            return self::SUCCESS;
        }

        // Trois jours après l'expiration, une page de paiement ne changera plus.
        SaasCheckout::where('status', 'pending')->where('expires_at', '>', now()->subDays(3))->each(function (SaasCheckout $checkout) use ($confirm): void {
            try {
                $confirm->handle($checkout);
            } catch (Throwable $e) {
                report($e);
            }
        });

        return self::SUCCESS;
    }
}
