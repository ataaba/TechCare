<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::create('quotes', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            $table->string('reference', 30);
            $table->unique(['tenant_id', 'ticket_id']);
            $table->unique(['tenant_id', 'reference']);
        });

        TenantSchema::create('quote_versions', function (Blueprint $table) {
            TenantSchema::reference($table, 'quote_id', 'quotes');
            $table->unsignedSmallInteger('number');
            $table->string('status', 12)->default('draft');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('discount_total')->default(0);
            $table->unsignedBigInteger('tax_total')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->date('valid_until')->nullable();
            $table->unsignedSmallInteger('delay_days')->nullable();
            $table->string('conditions', 2000)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decided_via', 10)->nullable();
            TenantSchema::reference($table, 'decided_by_id', 'users', nullable: true);
            $table->string('signature_path')->nullable();
            $table->unique(['quote_id', 'number']);
        });

        TenantSchema::create('quote_lines', function (Blueprint $table) {
            TenantSchema::reference($table, 'quote_version_id', 'quote_versions');
            TenantSchema::reference($table, 'catalog_item_id', 'catalog_items', nullable: true);
            $table->string('description');
            // Quantité en millièmes (1,5 heure = 1500) : jamais de flottant.
            $table->unsignedBigInteger('quantity_milli');
            $table->unsignedBigInteger('unit_price');
            $table->unsignedInteger('discount_bps')->default(0);
            $table->unsignedInteger('tax_rate_bps')->default(0);
            $table->unsignedBigInteger('net');
            $table->unsignedBigInteger('tax');
        });
    }

    public function down(): void
    {
        foreach (['quote_lines', 'quote_versions', 'quotes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
