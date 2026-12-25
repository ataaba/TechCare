<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Écritures financières : on ajoute, on ne modifie ni ne supprime (correction par avoir). */
    private const APPEND_ONLY = ['invoices', 'invoice_lines', 'credit_notes', 'payments'];

    public function up(): void
    {
        TenantSchema::create('cash_sessions', function (Blueprint $table) {
            TenantSchema::reference($table, 'user_id', 'users');
            TenantSchema::reference($table, 'agency_id', 'agencies');
            $table->unsignedBigInteger('opening_float');
            $table->timestamp('closed_at')->nullable();
            $table->bigInteger('expected_cash')->nullable();
            $table->unsignedBigInteger('counted_cash')->nullable();
            $table->bigInteger('difference')->nullable();
            $table->string('justification', 500)->nullable();
        });
        DB::statement('create unique index cash_sessions_one_open on cash_sessions (tenant_id, user_id) where closed_at is null');

        TenantSchema::create('invoices', function (Blueprint $table) {
            $table->string('reference', 30);
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'issued_by_id', 'users');
            $table->jsonb('customer');
            // Figé à l'émission, comme le client.
            $table->jsonb('issuer');
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('tax_total');
            $table->unsignedBigInteger('total');
            $table->unique(['tenant_id', 'reference']);
        });

        TenantSchema::create('invoice_lines', function (Blueprint $table) {
            TenantSchema::reference($table, 'invoice_id', 'invoices');
            $table->string('description');
            $table->unsignedBigInteger('quantity_milli');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedInteger('discount_bps')->default(0);
            $table->unsignedInteger('tax_rate_bps')->default(0);
            $table->unsignedBigInteger('net');
            $table->unsignedBigInteger('tax');
        });

        TenantSchema::create('credit_notes', function (Blueprint $table) {
            $table->string('reference', 30);
            TenantSchema::reference($table, 'invoice_id', 'invoices');
            TenantSchema::reference($table, 'issued_by_id', 'users');
            $table->unsignedBigInteger('amount');
            $table->string('reason', 500);
            $table->unique(['tenant_id', 'reference']);
        });

        TenantSchema::create('payments', function (Blueprint $table) {
            $table->string('reference', 30);
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'recorded_by_id', 'users');
            TenantSchema::reference($table, 'cash_session_id', 'cash_sessions', nullable: true);
            // Négatif pour un remboursement.
            $table->bigInteger('amount');
            $table->string('method', 15);
            $table->string('external_reference', 80)->nullable();
            $table->string('note', 500)->nullable();
            $table->uuid('idempotency_key');
            $table->unique(['tenant_id', 'reference']);
            $table->unique(['tenant_id', 'idempotency_key']);
            $table->unique(['tenant_id', 'method', 'external_reference']);
        });

        foreach (self::APPEND_ONLY as $name) {
            DB::statement("revoke update, delete on {$name} from ".config('techcare.database_app_role'));
        }
    }

    public function down(): void
    {
        foreach (['payments', 'credit_notes', 'invoice_lines', 'invoices', 'cash_sessions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
