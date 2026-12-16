<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->bigInteger('amount_minor'); // minor units (fils / halalas)
            $table->boolean('taxable')->default(true);
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->string('number', 20);
            $table->unique(['school_id', 'number']);
            $table->string('currency', 3);
            $table->bigInteger('subtotal_minor');
            $table->bigInteger('vat_minor');
            $table->bigInteger('total_minor');
            $table->string('status', 20)->default('Unpaid'); // Unpaid, Paid, Refunded
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->bigInteger('amount_minor');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('amount_minor');
            $table->string('method', 20); // card, bank_transfer, cash
            $table->string('reference', 64)->unique(); // idempotency key for gateway webhooks
            $table->string('status', 20)->default('Succeeded'); // Succeeded, Failed, Refunded
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 10); // email, whatsapp, sms
            $table->string('direction', 3); // in, out
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('to_address')->nullable();
            $table->string('subject')->nullable();
            $table->text('body');
            $table->string('status', 15)->default('Sent'); // Sent, Delivered, Read, Failed
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('from_number', 30);
            $table->string('outcome', 30); // Answered, Missed, Tour Booked, Callback Requested
            $table->string('language', 5)->default('en');
            $table->string('department')->nullable();
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamps();
        });

        Schema::create('workflows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('trigger', 40); // inquiry.created, application.stage_changed, document.rejected, payment.received
            $table->json('actions'); // [{type, ...}]
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('runs_count')->default(0);
            $table->timestamps();
        });

        Schema::create('workflow_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workflow_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('idempotency_key', 120)->unique();
            $table->string('status', 15)->default('Done');
            $table->json('log')->nullable();
            $table->timestamps();
        });

        Schema::create('knowledge_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('language', 5)->default('en');
            $table->string('topic', 40); // fees, seats, admissions, campuses, documents, general
            $table->string('question');
            $table->text('answer');
            $table->timestamps();
        });

        Schema::create('marketing_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('channel', 30);
            $table->bigInteger('spend_minor')->default(0);
            $table->timestamps();
        });

        Schema::create('sis_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->nullable()->constrained()->nullOnDelete();
            $table->string('target', 30)->default('SIS (fake)');
            $table->string('status', 15); // Success, Failed, Pending
            $table->json('payload');
            $table->timestamps();
        });

        Schema::create('integration_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('service', 30); // whatsapp, telephony, sms, email, payments, lead_sources, calendar, sis, llm
            $table->string('driver', 20)->default('fake'); // fake, real, null
            $table->timestamps();
            $table->unique(['school_id', 'service']);
        });
    }

    public function down(): void
    {
        foreach (['integration_settings', 'sis_sync_logs', 'marketing_campaigns', 'knowledge_entries', 'workflow_runs', 'workflows', 'calls', 'messages', 'payments', 'invoice_lines', 'invoices', 'fee_items'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
