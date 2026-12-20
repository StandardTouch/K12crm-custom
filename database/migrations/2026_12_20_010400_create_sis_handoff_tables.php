<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): admissions handoff queue, reconciliation items, and the outbox of outside writes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_handoffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->unique()->constrained('applications')->cascadeOnDelete();
            $table->string('idempotency_key', 80)->unique();
            $table->string('status', 15)->default('waiting');
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('sis_enrollments')->nullOnDelete();
            $table->text('error')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });

        Schema::create('sis_reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('handoff_id')->nullable()->constrained('sis_handoffs')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->json('candidates');
            $table->string('status', 10)->default('open');
            $table->string('resolution', 20)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });

        Schema::create('sis_sync_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3);
            $table->string('target', 20);
            $table->string('action', 60);
            $table->string('idempotency_key', 120)->unique();
            $table->string('status', 10)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->json('payload');
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_sync_events');
        Schema::dropIfExists('sis_reconciliation_items');
        Schema::dropIfExists('sis_handoffs');
    }
};
