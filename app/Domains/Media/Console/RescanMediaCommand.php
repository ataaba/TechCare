<?php

namespace App\Domains\Media\Console;

use App\Domains\Media\Actions\DirectUpload;
use App\Domains\Media\Jobs\ScanMedia;
use App\Domains\Media\Models\Media;
use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** REC-05 : après une panne de l'antivirus, les fichiers restés en quarantaine sont repris. */
class RescanMediaCommand extends Command
{
    protected $signature = 'media:rescan';

    protected $description = 'Relance l’analyse des fichiers en attente depuis plus de 30 minutes';

    public function handle(TenantContext $context, DirectUpload $uploads): int
    {
        $count = 0;

        foreach (Tenant::pluck('id') as $tenantId) {
            $context->run($tenantId, function () use (&$count, $uploads): void {
                foreach (Media::where('status', 'pending')->where('updated_at', '<', now()->subMinutes(30))->pluck('id') as $id) {
                    ScanMedia::dispatch($id);
                    $count++;
                }

                // Envoi direct abandonné depuis un jour : les morceaux sont supprimés.
                foreach (Media::where('status', 'uploading')->where('created_at', '<', now()->subDay())->get() as $stale) {
                    $uploads->cancel($stale);
                }
            });
        }

        $this->info("{$count} fichier(s) relancé(s).");

        return self::SUCCESS;
    }
}
