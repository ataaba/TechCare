<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vide : la durée par défaut de l'entreprise s'applique. Zéro : pas de garantie.
        Schema::table('catalog_items', fn (Blueprint $table) => $table->unsignedSmallInteger('warranty_days')->nullable());

        TenantSchema::create('warranties', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'catalog_item_id', 'catalog_items', nullable: true);
            $table->string('label');
            $table->date('starts_on');
            $table->date('ends_on');
        });

        TenantSchema::create('warranty_claims', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'warranty_id', 'warranties', nullable: true);
            TenantSchema::reference($table, 'recorded_by_id', 'users');
            $table->string('description', 2000);
            $table->string('decision', 10)->default('pending');
            $table->string('decision_reason', 500)->nullable();
            TenantSchema::reference($table, 'decided_by_id', 'users', nullable: true);
            $table->timestamp('decided_at')->nullable();
            // Coût hors pièces et temps saisis sur l'intervention (déplacement, sous-traitance).
            $table->unsignedBigInteger('extra_cost')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');
        Schema::dropIfExists('warranties');
        Schema::table('catalog_items', fn (Blueprint $table) => $table->dropColumn('warranty_days'));
    }
};
