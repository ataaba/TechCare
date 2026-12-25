<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::create('receptions', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            $table->string('reference', 30);
            $table->string('condition', 1000);
            $table->string('accessories', 500)->nullable();
            $table->string('serial_number', 80)->nullable();
            $table->string('visible_defects', 1000)->nullable();
            TenantSchema::reference($table, 'received_by_id', 'users');
            $table->string('signature_path');
            $table->timestamp('returned_at')->nullable();
            $table->unique(['tenant_id', 'reference']);
        });

        // Un seul appareil en dépôt à la fois ; il peut revenir sous garantie.
        DB::statement('create unique index receptions_one_open on receptions (tenant_id, ticket_id) where returned_at is null');

        TenantSchema::create('handovers', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'user_id', 'users');
            $table->string('recipient_name');
            $table->string('signature_path');
        });

        TenantSchema::create('custody_transfers', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'user_id', 'users');
            $table->string('from_location', 120);
            $table->string('to_location', 120);
            $table->string('note', 500)->nullable();
        });

        TenantSchema::create('diagnostics', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            $table->text('findings');
            $table->text('tests')->nullable();
            $table->text('probable_cause')->nullable();
            $table->text('parts')->nullable();
            $table->text('labour')->nullable();
            $table->text('risks')->nullable();
            $table->text('report')->nullable();
            $table->unsignedSmallInteger('estimated_days')->nullable();
            $table->unsignedBigInteger('fee')->default(0);
            $table->unique(['tenant_id', 'ticket_id']);
        });

        TenantSchema::create('diagnostic_revisions', function (Blueprint $table) {
            TenantSchema::reference($table, 'diagnostic_id', 'diagnostics');
            TenantSchema::reference($table, 'user_id', 'users');
            $table->jsonb('snapshot');
        });
    }

    public function down(): void
    {
        foreach (['diagnostic_revisions', 'diagnostics', 'custody_transfers', 'handovers', 'receptions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
