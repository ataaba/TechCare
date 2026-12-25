<?php

namespace App\Domains\Tenancy\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class TenantSchema
{
    /**
     * Table métier : ULID, tenant_id, unicité composite (cible des clés étrangères) et RLS.
     *
     * @param  callable(Blueprint): void  $columns
     */
    public static function create(string $name, callable $columns): void
    {
        Schema::create($name, function (Blueprint $table) use ($columns): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained();
            $columns($table);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });

        RowLevelSecurity::enable($name);
    }

    /** Colonne pointant vers une table métier de la même entreprise. */
    public static function reference(Blueprint $table, string $column, string $on, bool $nullable = false): void
    {
        $table->ulid($column)->nullable($nullable);
        $table->foreign(['tenant_id', $column])->references(['tenant_id', 'id'])->on($on);
        $table->index(['tenant_id', $column]);
    }
}
