<?php

use App\Domains\Identity\Actions\SyncRolesAndPermissions;
use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::create('contracts', function (Blueprint $table) {
            $table->string('reference', 30);
            TenantSchema::reference($table, 'customer_id', 'customers');
            TenantSchema::reference($table, 'agency_id', 'agencies');
            TenantSchema::reference($table, 'category_id', 'service_categories');
            TenantSchema::reference($table, 'created_by_id', 'users');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('auto_renew')->default(false);
            $table->unsignedSmallInteger('duration_months');
            // Vide : pas de visite préventive, ou pas de facturation périodique.
            $table->unsignedSmallInteger('visit_every_months')->nullable();
            $table->date('next_visit_on')->nullable();
            $table->unsignedSmallInteger('billing_every_months')->nullable();
            $table->date('next_billing_on')->nullable();
            $table->unsignedBigInteger('price')->default(0);
            $table->string('coverage', 2000)->nullable();
            $table->string('exclusions', 2000)->nullable();
            $table->unsignedSmallInteger('sla_hours')->nullable();
            $table->unsignedSmallInteger('max_interventions')->nullable();
            $table->string('status', 12)->default('active');
            $table->unique(['tenant_id', 'reference']);
        });

        TenantSchema::create('contract_sites', function (Blueprint $table) {
            TenantSchema::reference($table, 'contract_id', 'contracts');
            $table->string('name', 120);
            $table->string('address');
        });

        // Parc couvert, éventuellement rattaché à un site.
        TenantSchema::create('contract_equipments', function (Blueprint $table) {
            TenantSchema::reference($table, 'contract_id', 'contracts');
            TenantSchema::reference($table, 'equipment_id', 'equipments');
            TenantSchema::reference($table, 'site_id', 'contract_sites', nullable: true);
            $table->unique(['tenant_id', 'contract_id', 'equipment_id']);
        });

        Schema::table('tickets', function (Blueprint $table) {
            TenantSchema::reference($table, 'contract_id', 'contracts', nullable: true);
        });

        // Une facture ou un règlement porte sur un dossier, ou sur une période de contrat.
        foreach (['invoices', 'payments'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->ulid('ticket_id')->nullable()->change();
                TenantSchema::reference($table, 'contract_id', 'contracts', nullable: true);
            });
            DB::statement("alter table {$name} add constraint {$name}_one_subject check ((ticket_id is null) <> (contract_id is null))");
        }

        Schema::table('invoices', function (Blueprint $table) {
            $table->date('period_start')->nullable();
            // Une période ne se facture qu'une fois (hors facture annulée puis refaite à la main).
            $table->index(['tenant_id', 'contract_id', 'period_start']);
        });

        app(SyncRolesAndPermissions::class)->handle();
    }

    public function down(): void
    {
        foreach (['invoices', 'payments'] as $name) {
            DB::statement("alter table {$name} drop constraint {$name}_one_subject");
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropForeign(['tenant_id', 'contract_id']);
                $table->dropColumn($name === 'invoices' ? ['contract_id', 'period_start'] : ['contract_id']);
            });
        }

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'contract_id']);
            $table->dropColumn('contract_id');
        });

        foreach (['contract_equipments', 'contract_sites', 'contracts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
