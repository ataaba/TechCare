<?php

use App\Domains\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::create('customers', function (Blueprint $table) {
            $table->string('type', 10)->default('individual');
            $table->string('name');
            $table->string('contact_name');
            $table->string('phone', 20);
            $table->string('email');
            $table->string('address')->nullable();
            $table->string('contact_preference', 10)->default('email');
            $table->unique(['tenant_id', 'phone']);
        });

        TenantSchema::create('contacts', function (Blueprint $table) {
            TenantSchema::reference($table, 'customer_id', 'customers');
            $table->string('name');
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('role', 60)->nullable();
        });

        TenantSchema::create('equipments', function (Blueprint $table) {
            TenantSchema::reference($table, 'customer_id', 'customers');
            $table->string('brand', 80)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('serial_number', 80)->nullable();
            $table->string('notes', 1000)->nullable();
        });

        TenantSchema::create('tickets', function (Blueprint $table) {
            $table->string('reference', 30);
            TenantSchema::reference($table, 'customer_id', 'customers');
            TenantSchema::reference($table, 'agency_id', 'agencies');
            TenantSchema::reference($table, 'equipment_id', 'equipments', nullable: true);
            TenantSchema::reference($table, 'category_id', 'service_categories');
            // Contact propre au dossier : les messages ne partent qu'à l'adresse de la demande.
            $table->string('contact_name');
            $table->string('contact_phone', 20);
            $table->string('contact_email');
            $table->string('channel', 10);
            $table->string('service_mode', 10)->default('atelier');
            $table->text('description');
            $table->string('address')->nullable();
            $table->string('availability')->nullable();
            $table->string('requested_urgency', 10)->nullable();
            $table->string('priority', 10)->nullable();
            $table->string('status', 30);
            $table->string('status_before_hold', 30)->nullable();
            $table->unsignedInteger('version')->default(1);
            TenantSchema::reference($table, 'technician_id', 'users', nullable: true);
            $table->timestamp('appointment_at')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('consented_at');
            $table->uuid('submission_id')->nullable();
            $table->unique(['tenant_id', 'reference']);
            $table->unique(['tenant_id', 'submission_id']);
            $table->index(['tenant_id', 'status']);
        });

        TenantSchema::create('ticket_status_events', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            TenantSchema::reference($table, 'user_id', 'users', nullable: true);
            $table->string('reason', 500)->nullable();
            $table->boolean('is_exception')->default(false);
        });

        TenantSchema::create('assignments', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'technician_id', 'users');
            TenantSchema::reference($table, 'assigned_by_id', 'users');
        });

        TenantSchema::create('ticket_messages', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'user_id', 'users', nullable: true);
            $table->text('body');
            $table->boolean('is_internal')->default(false);
        });

        TenantSchema::create('media', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            TenantSchema::reference($table, 'uploaded_by_id', 'users', nullable: true);
            $table->string('stage', 12)->default('request');
            $table->string('kind', 6);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 60);
            $table->unsignedBigInteger('size');
            $table->string('status', 10)->default('pending');
        });

        TenantSchema::create('otp_codes', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets');
            $table->string('code_hash');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
        });

        TenantSchema::create('notification_logs', function (Blueprint $table) {
            TenantSchema::reference($table, 'ticket_id', 'tickets', nullable: true);
            $table->string('event', 40);
            $table->string('channel', 10)->default('mail');
            $table->string('recipient');
            $table->string('status', 10)->default('queued');
            $table->timestamp('sent_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['notification_logs', 'otp_codes', 'media', 'ticket_messages', 'assignments', 'ticket_status_events', 'tickets', 'equipments', 'contacts', 'customers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
