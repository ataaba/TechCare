<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tentatives de paiement en ligne d'une facture d'abonnement. */
    public function up(): void
    {
        Schema::create('saas_checkouts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('saas_invoice_id')->constrained();
            $table->string('reference', 60)->unique();
            $table->unsignedBigInteger('amount');
            $table->string('status', 10)->default('pending');
            $table->string('payment_url', 500);
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saas_checkouts');
    }
};
