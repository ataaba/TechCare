<?php

namespace App\Domains\Tenancy\Actions;

use App\Domains\Tenancy\Models\Tenant;
use App\Domains\Tenancy\Support\NumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Chaque rubrique envoyée remplace la sienne ; les rubriques absentes sont conservées.
 */
class UpdateCompany
{
    /** @param  array<string, mixed>  $data */
    public function handle(Tenant $tenant, array $data): void
    {
        DB::transaction(function () use ($tenant, $data): void {
            $locked = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('settings', $data)) {
                $data['settings'] = [...($locked->settings ?? []), ...$data['settings']];

                // Deux documents avec le même préfixe se confondraient.
                $prefixes = [...NumberGenerator::PREFIXES, ...($data['settings']['numbering'] ?? [])];

                if (count(array_unique($prefixes)) !== count($prefixes)) {
                    throw ValidationException::withMessages(['settings.numbering' => 'Chaque document doit avoir un préfixe différent.']);
                }
            }

            $locked->update($data);
        });
    }
}
