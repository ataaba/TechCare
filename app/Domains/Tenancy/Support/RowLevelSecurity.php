<?php

namespace App\Domains\Tenancy\Support;

use Illuminate\Support\Facades\DB;

class RowLevelSecurity
{
    /**
     * À appeler dans la migration de chaque table portant tenant_id.
     * Avec $allowPlatformRows, les lignes sans entreprise restent visibles hors contexte.
     */
    public static function enable(string $table, bool $allowPlatformRows = false): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $current = "nullif(current_setting('app.tenant_id', true), '')";
        $rule = $allowPlatformRows ? "tenant_id is not distinct from {$current}" : "tenant_id = {$current}";

        DB::statement("alter table {$table} enable row level security");
        DB::statement("create policy tenant_isolation on {$table} using ({$rule}) with check ({$rule})");
    }
}
