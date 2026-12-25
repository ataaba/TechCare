<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::create('work_orders', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            $table->text('report')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unique(['tenant_id', 'ticket_id']);
        });

        TenantSchema::create('checklist_items', function (Blueprint $table) {
            TenantSchema::reference($table, 'work_order_id', 'work_orders');
            $table->string('label', 200);
            $table->timestamp('done_at')->nullable();
            TenantSchema::reference($table, 'done_by_id', 'users', nullable: true);
        });

        TenantSchema::create('time_entries', function (Blueprint $table) {
            TenantSchema::reference($table, 'work_order_id', 'work_orders');
            TenantSchema::reference($table, 'user_id', 'users');
            $table->unsignedInteger('minutes');
            $table->date('spent_on');
            $table->string('note', 500)->nullable();
        });

        TenantSchema::create('consumables', function (Blueprint $table) {
            TenantSchema::reference($table, 'work_order_id', 'work_orders');
            TenantSchema::reference($table, 'catalog_item_id', 'catalog_items', nullable: true);
            $table->string('label');
            $table->unsignedBigInteger('quantity_milli');
            $table->unsignedBigInteger('unit_cost')->default(0);
        });

        TenantSchema::create('quality_checks', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'checked_by_id', 'users');
            $table->boolean('passed');
            $table->string('notes', 1000)->nullable();
        });
    }

    public function down(): void
    {
        foreach (['quality_checks', 'consumables', 'time_entries', 'checklist_items', 'work_orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
