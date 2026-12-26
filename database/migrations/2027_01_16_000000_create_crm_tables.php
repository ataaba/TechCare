<?php

use App\Domains\Identity\Actions\SyncRolesAndPermissions;
use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::create('prospects', function (Blueprint $table) {
            $table->string('type', 10);
            $table->string('name');
            $table->string('contact_name')->nullable();
            $table->string('phone', 20);
            $table->string('email')->nullable();
            $table->string('source', 60)->nullable();
            TenantSchema::reference($table, 'owner_id', 'users');
            $table->string('stage', 12)->default('nouveau');
            $table->unsignedBigInteger('estimated_amount')->default(0);
            $table->date('next_follow_up_on')->nullable();
            $table->string('lost_reason', 500)->nullable();
            TenantSchema::reference($table, 'customer_id', 'customers', nullable: true);
            $table->timestamp('converted_at')->nullable();
        });

        // Historique des échanges : on ajoute seulement.
        TenantSchema::create('prospect_notes', function (Blueprint $table) {
            TenantSchema::reference($table, 'prospect_id', 'prospects');
            TenantSchema::reference($table, 'user_id', 'users');
            $table->string('body', 2000);
        });

        // Commercial qui a apporté le client : base de sa commission.
        Schema::table('customers', function (Blueprint $table) {
            TenantSchema::reference($table, 'sales_owner_id', 'users', nullable: true);
        });

        TenantSchema::create('commissions', function (Blueprint $table) {
            TenantSchema::reference($table, 'user_id', 'users');
            $table->string('month', 7);
            // Encaissements nets des remboursements.
            $table->bigInteger('base');
            $table->unsignedInteger('rate_bps');
            $table->bigInteger('amount');
            $table->string('status', 10)->default('draft');
            TenantSchema::reference($table, 'validated_by_id', 'users', nullable: true);
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->unique(['tenant_id', 'user_id', 'month']);
        });

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::dropIfExists('commissions');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'sales_owner_id']);
            $table->dropColumn('sales_owner_id');
        });
        Schema::dropIfExists('prospect_notes');
        Schema::dropIfExists('prospects');
    }
};
