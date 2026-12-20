<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS), lane B: school notices by audience, and one delivery row per message or portal item. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->text('body_en');
            $table->text('body_ar')->nullable();
            $table->string('audience_type', 20); // school, campus, grade, section, class_group, students
            $table->json('audience_ids')->nullable();
            $table->json('recipients'); // guardians, students, staff
            $table->json('channels'); // portal, email, sms, whatsapp
            $table->string('status', 20)->default('draft'); // draft, pending_approval, scheduled, sending, sent, rejected
            $table->timestamp('scheduled_for')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'status', 'scheduled_for']);
        });

        Schema::create('sis_notice_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('notice_id')->nullable()->constrained('sis_notices')->cascadeOnDelete();
            $table->string('kind', 20); // notice, absence, late
            $table->foreignId('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 12); // portal, email, sms, whatsapp
            $table->string('status', 20); // portal, sent, failed, skipped_opt_out, skipped_no_contact
            $table->string('provider_id', 120)->nullable();
            $table->string('error', 255)->nullable();
            $table->string('dedupe_key', 160)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'dedupe_key']);
            $table->index(['school_id', 'notice_id']);
            $table->index(['school_id', 'guardian_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_notice_deliveries');
        Schema::dropIfExists('sis_notices');
    }
};
