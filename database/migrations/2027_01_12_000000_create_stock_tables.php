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
        TenantSchema::create('suppliers', function (Blueprint $table) {
            $table->string('name', 120);
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unique(['tenant_id', 'name']);
        });

        TenantSchema::create('stock_locations', function (Blueprint $table) {
            TenantSchema::reference($table, 'agency_id', 'agencies');
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->unique(['tenant_id', 'agency_id', 'name']);
        });

        Schema::table('catalog_items', function (Blueprint $table) {
            $table->boolean('stock_tracked')->default(false);
            $table->boolean('serialized')->default(false);
            $table->unsignedBigInteger('purchase_price')->nullable();
            $table->unsignedBigInteger('min_stock_milli')->default(0);
            TenantSchema::reference($table, 'supplier_id', 'suppliers', nullable: true);
        });

        TenantSchema::create('stock_levels', function (Blueprint $table) {
            TenantSchema::reference($table, 'location_id', 'stock_locations');
            TenantSchema::reference($table, 'catalog_item_id', 'catalog_items');
            // Signé : une entreprise peut autoriser le stock négatif.
            $table->bigInteger('quantity_milli')->default(0);
            $table->unique(['tenant_id', 'location_id', 'catalog_item_id']);
        });

        // Journal : on ajoute, on ne modifie jamais.
        TenantSchema::create('stock_movements', function (Blueprint $table) {
            TenantSchema::reference($table, 'location_id', 'stock_locations');
            TenantSchema::reference($table, 'catalog_item_id', 'catalog_items');
            TenantSchema::reference($table, 'ticket_id', 'tickets', nullable: true);
            TenantSchema::reference($table, 'supplier_id', 'suppliers', nullable: true);
            TenantSchema::reference($table, 'user_id', 'users');
            $table->string('kind', 15);
            $table->bigInteger('quantity_milli');
            $table->unsignedBigInteger('unit_cost')->nullable();
            $table->string('serial', 80)->nullable();
            $table->string('reason', 500)->nullable();
        });

        TenantSchema::create('stock_reservations', function (Blueprint $table) {
            TenantSchema::reference($table, 'location_id', 'stock_locations');
            TenantSchema::reference($table, 'catalog_item_id', 'catalog_items');
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'user_id', 'users');
            // Ce qui reste réservé ; zéro une fois consommé ou libéré.
            $table->unsignedBigInteger('quantity_milli');
        });

        // Pièces suivies par numéro de série.
        TenantSchema::create('stock_units', function (Blueprint $table) {
            TenantSchema::reference($table, 'location_id', 'stock_locations');
            TenantSchema::reference($table, 'catalog_item_id', 'catalog_items');
            TenantSchema::reference($table, 'ticket_id', 'tickets', nullable: true);
            $table->string('serial', 80);
            $table->boolean('in_stock')->default(true);
            $table->unique(['tenant_id', 'catalog_item_id', 'serial']);
        });

        Schema::table('consumables', function (Blueprint $table) {
            TenantSchema::reference($table, 'location_id', 'stock_locations', nullable: true);
            $table->string('serial', 80)->nullable();
        });

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        Schema::table('consumables', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'location_id']);
            $table->dropColumn(['location_id', 'serial']);
        });

        foreach (['stock_units', 'stock_reservations', 'stock_movements', 'stock_levels'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('catalog_items', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'supplier_id']);
            $table->dropColumn(['stock_tracked', 'serialized', 'purchase_price', 'min_stock_milli', 'supplier_id']);
        });

        Schema::dropIfExists('stock_locations');
        Schema::dropIfExists('suppliers');
    }
};
