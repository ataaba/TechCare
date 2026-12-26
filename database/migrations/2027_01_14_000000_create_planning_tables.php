<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            // Délai contractuel : suspendu tant qu'on attend le client ou les pièces.
            $table->timestamp('sla_paused_at')->nullable();
            $table->unsignedInteger('sla_paused_minutes')->default(0);
            $table->timestamp('sla_alerted_at')->nullable();
        });

        TenantSchema::create('planned_slots', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'technician_id', 'users');
            TenantSchema::reference($table, 'created_by_id', 'users');
            $table->string('kind', 10);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 10)->default('planned');
            $table->string('address')->nullable();
            // Frais de déplacement annoncés ; ils se facturent par une ligne du devis.
            $table->unsignedBigInteger('fee')->default(0);
            $table->string('notes', 1000)->nullable();
            $table->index(['tenant_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planned_slots');
        Schema::table('tickets', fn (Blueprint $table) => $table->dropColumn(['sla_paused_at', 'sla_paused_minutes', 'sla_alerted_at']));
    }
};
