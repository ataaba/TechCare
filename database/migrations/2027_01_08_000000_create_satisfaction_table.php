<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::create('satisfaction_responses', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            $table->unsignedSmallInteger('rating');
            $table->string('comment', 1000)->nullable();
            $table->unique(['tenant_id', 'ticket_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satisfaction_responses');
    }
};
