<?php

namespace App\Domains\Contracts\Console;

use App\Domains\Contracts\Actions\RunContract;
use App\Domains\Contracts\Models\Contract;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Throwable;

class RunContractsCommand extends Command
{
    protected $signature = 'contracts:run';

    protected $description = 'Renouvelle les contrats, émet les factures dues et crée les visites préventives';

    public function handle(TenantContext $context, RunContract $run): int
    {
        $failed = 0;

        foreach (Tenant::where('is_active', true)->whereNull('suspended_at')->pluck('id') as $tenantId) {
            $context->run($tenantId, function () use ($run, &$failed): void {
                foreach (Contract::where('status', 'active')->get() as $contract) {
                    // Un contrat en erreur ne bloque pas les autres.
                    try {
                        $run->handle($contract);
                    } catch (Throwable $e) {
                        report($e);
                        $failed++;
                    }
                }
            });
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
