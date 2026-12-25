<?php

use App\Domains\Tenancy\Support\RowLevelSecurity;
use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('legal_name')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->string('tax_number', 50)->nullable();
            $table->string('logo_path')->nullable();
            $table->jsonb('settings')->nullable();
        });

        Schema::create('sequences', function (Blueprint $table) {
            $table->foreignUlid('tenant_id')->constrained();
            $table->string('type', 30);
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('value');
            $table->primary(['tenant_id', 'type', 'year']);
        });
        RowLevelSecurity::enable('sequences');

        TenantSchema::create('taxes', function (Blueprint $table) {
            $table->string('name', 60);
            // En centièmes de pour cent : 18 % = 1800.
            $table->unsignedInteger('rate_bps');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unique(['tenant_id', 'name']);
        });

        TenantSchema::create('service_categories', function (Blueprint $table) {
            $table->string('name', 80);
            $table->boolean('is_active')->default(true);
            $table->unique(['tenant_id', 'name']);
        });

        TenantSchema::create('catalog_items', function (Blueprint $table) {
            $table->string('type', 10);
            $table->string('name');
            $table->string('reference', 60)->nullable();
            $table->unsignedBigInteger('unit_price');
            TenantSchema::reference($table, 'category_id', 'service_categories', nullable: true);
            TenantSchema::reference($table, 'tax_id', 'taxes', nullable: true);
            $table->boolean('is_active')->default(true);
            $table->unique(['tenant_id', 'reference']);
        });

        DB::statement('create unique index taxes_one_default on taxes (tenant_id) where is_default');
    }

    public function down(): void
    {
        foreach (['catalog_items', 'service_categories', 'taxes', 'sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
