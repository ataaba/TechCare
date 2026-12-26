<?php

namespace App\Domains\Platform\Console;

use App\Domains\Platform\Actions\RunSubscription;
use App\Domains\Tenancy\Models\Tenant;
use Illuminate\Console\Command;

class RunSubscriptionsCommand extends Command
{
    protected $signature = 'saas:run';

    protected $description = 'Facture les abonnements, relance et suspend les impayés';

    public function handle(RunSubscription $run): int
    {
        Tenant::where('is_active', true)->whereNotNull('plan_id')->get()->each($run->handle(...));

        return self::SUCCESS;
    }
}
