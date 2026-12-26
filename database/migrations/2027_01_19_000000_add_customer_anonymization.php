<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('anonymized_at')->nullable();
        });

        // Le journal est en ajout seul pour l'application. Cette fonction est la seule exception :
        // elle vide les valeurs enregistrées, sans supprimer de ligne, dans l'entreprise courante.
        DB::unprepared(<<<'SQL'
            create or replace function scrub_activity_log(subjects text[]) returns void
            language sql security definer set search_path = public, pg_temp as $$
                update activity_log set attribute_changes = null, properties = null
                where subject_id = any(subjects) and tenant_id = nullif(current_setting('app.tenant_id', true), '')
            $$
        SQL);
        DB::statement('revoke all on function scrub_activity_log(text[]) from public');
        DB::statement('grant execute on function scrub_activity_log(text[]) to '.config('techcare.database_app_role'));
    }

    public function down(): void
    {
        DB::statement('drop function if exists scrub_activity_log(text[])');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('anonymized_at');
        });
    }
};
