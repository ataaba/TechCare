<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Tables de la plateforme : communes à toutes les entreprises, donc sans RLS.
        Schema::create('plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 20)->unique();
            $table->string('name', 60);
            $table->unsignedBigInteger('monthly_price');
            $table->unsignedSmallInteger('max_agencies');
            $table->unsignedSmallInteger('max_users');
            // Vide : pas de limite tant que les coûts ne sont pas mesurés.
            $table->unsignedInteger('max_storage_mb')->nullable();
            $table->jsonb('features');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Tarifs du cahier des charges, non validés : modifiables dans la console.
        foreach ([['starter', 'Starter', 5000, 1, 2, []], ['pro', 'Pro', 10000, 1, 5, ['stock']], ['business', 'Business', 20000, 3, 15, ['stock', 'contracts', 'reporting']]] as [$code, $name, $price, $agencies, $users, $features]) {
            DB::table('plans')->insert([
                'id' => strtolower((string) Str::ulid()), 'code' => $code, 'name' => $name, 'monthly_price' => $price,
                'max_agencies' => $agencies, 'max_users' => $users, 'features' => json_encode($features),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        Schema::table('tenants', function (Blueprint $table) {
            // Vide : entreprise sans abonnement (ATAABA elle-même), sans limites.
            $table->foreignUlid('plan_id')->nullable()->constrained('plans');
            $table->timestamp('trial_ends_at')->nullable();
            $table->date('paid_until')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 200)->nullable();
        });

        Schema::create('saas_invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained();
            $table->string('reference', 30)->unique();
            $table->string('plan_code', 20);
            $table->unsignedBigInteger('amount');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 10)->default('due');
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('method', 20)->nullable();
            $table->string('external_reference', 80)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'period_start']);
        });
        // « migrate:fresh » supprime les tables mais pas les séquences.
        DB::statement('create sequence if not exists saas_invoice_numbers');
        DB::statement('grant usage, select on sequence saas_invoice_numbers to '.config('techcare.database_app_role'));

        TenantSchema::create('support_grants', function (Blueprint $table) {
            TenantSchema::reference($table, 'granted_by_id', 'users');
            $table->string('reason', 500);
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_grants');
        Schema::dropIfExists('saas_invoices');
        DB::statement('drop sequence if exists saas_invoice_numbers');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn(['trial_ends_at', 'paid_until', 'suspended_at', 'suspension_reason']);
        });
        Schema::dropIfExists('plans');
    }
};
