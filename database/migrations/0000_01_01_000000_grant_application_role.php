<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Droits du rôle applicatif sur toutes les tables créées ensuite par le propriétaire. */
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        $role = config('techcare.database_app_role');
        throw_unless(preg_match('/^[a-z_]+$/', $role), RuntimeException::class, 'Nom de rôle invalide.');
        throw_unless(DB::selectOne('select 1 from pg_roles where rolname = ?', [$role]), RuntimeException::class, "Le rôle PostgreSQL {$role} n'existe pas.");

        DB::statement("grant usage on schema public to {$role}");
        DB::statement("alter default privileges in schema public grant select, insert, update, delete on tables to {$role}");
        DB::statement("alter default privileges in schema public grant usage, select on sequences to {$role}");
    }
};
