<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un paiement en ligne n'est saisi par personne.
        Schema::table('payments', fn (Blueprint $table) => $table->ulid('recorded_by_id')->nullable()->change());

        TenantSchema::create('online_payments', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'payment_id', 'payments', nullable: true);
            $table->unsignedBigInteger('amount');
            $table->string('provider', 30);
            $table->string('provider_reference', 120);
            // pending, paid, failed, review (argent reçu mais à traiter à la main).
            $table->string('status', 10)->default('pending');
            $table->uuid('idempotency_key');
            $table->unique(['tenant_id', 'provider', 'provider_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
    }
};
