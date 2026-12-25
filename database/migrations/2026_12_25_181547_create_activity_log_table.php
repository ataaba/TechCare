<?php

use App\Domains\Tenancy\Support\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->nullable()->index();
            $table->string('log_name')->nullable()->index();
            $table->text('description');
            $table->nullableUlidMorphs('subject', 'subject');
            $table->string('event')->nullable();
            $table->nullableUlidMorphs('causer', 'causer');
            $table->json('attribute_changes')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();
        });

        RowLevelSecurity::enable('activity_log', allowPlatformRows: true);

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('revoke update, delete on activity_log from '.config('techcare.database_app_role'));
        }
    }
};
