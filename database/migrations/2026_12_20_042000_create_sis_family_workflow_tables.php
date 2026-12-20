<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (SIS), lane B: family workflows. Parent-teacher conference slots, consent forms with typed
 * signatures (time and IP kept), school letters (PDF on request), and document requests that families upload to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_conference_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->date('event_date');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_conference_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained('sis_conference_events')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room', 40)->nullable();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->timestamp('booked_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'event_id']);
        });

        Schema::create('sis_consent_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('body_en');
            $table->text('body_ar')->nullable();
            $table->string('audience_type', 20);
            $table->json('audience_ids')->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 10)->default('open'); // open, closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_consent_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_id')->constrained('sis_consent_forms')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->string('status', 10)->default('pending'); // pending, signed, declined
            $table->string('signed_name', 120)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('signed_ip', 45)->nullable();
            $table->timestamp('last_chased_at')->nullable();
            $table->timestamps();
            $table->unique(['form_id', 'student_id']);
        });

        Schema::create('sis_school_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('body_en');
            $table->text('body_ar')->nullable();
            $table->date('issued_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_document_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->string('title', 120);
            $table->text('instructions')->nullable();
            $table->date('due_on')->nullable();
            $table->string('status', 12)->default('requested'); // requested, uploaded, cancelled
            $table->string('file_path')->nullable();
            $table->string('file_name', 255)->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_document_requests');
        Schema::dropIfExists('sis_school_letters');
        Schema::dropIfExists('sis_consent_responses');
        Schema::dropIfExists('sis_consent_forms');
        Schema::dropIfExists('sis_conference_slots');
        Schema::dropIfExists('sis_conference_events');
    }
};
