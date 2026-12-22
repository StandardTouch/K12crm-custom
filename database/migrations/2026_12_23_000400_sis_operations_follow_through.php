<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sis_safety_incidents', function (Blueprint $t) {
            $t->string('status', 10)->default('open');
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('close_note')->nullable();
            $t->timestamp('escalated_at')->nullable();
            $t->timestamp('escalation_acknowledged_at')->nullable();
            $t->timestamp('parent_notified_at')->nullable();
            $t->index(['school_id', 'status']);
        });

        Schema::create('sis_pickup_releases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('pickup_person_id')->nullable()->constrained('sis_pickup_people')->nullOnDelete();
            $t->foreignId('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $t->string('released_to_name', 120);
            $t->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('released_at');
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index(['school_id', 'student_id', 'released_at']);
        });

        Schema::table('sis_document_requests', function (Blueprint $t) {
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 300)->nullable();
        });

        Schema::table('sis_conference_events', function (Blueprint $t) {
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason', 300)->nullable();
        });

        Schema::table('sis_behaviour_records', function (Blueprint $t) {
            $t->timestamp('voided_at')->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('void_reason', 300)->nullable();
        });

        Schema::table('sis_house_points', function (Blueprint $t) {
            $t->foreignId('behaviour_record_id')->nullable()->constrained('sis_behaviour_records')->nullOnDelete();
            $t->timestamp('voided_at')->nullable();
        });

        Schema::table('sis_authority_submissions', function (Blueprint $t) {
            $t->json('skipped_rows')->nullable();
            $t->json('rejected_enrollment_ids')->nullable();
        });

        Schema::table('sis_import_batches', function (Blueprint $t) {
            $t->timestamp('undone_at')->nullable();
            $t->foreignId('undone_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sis_import_batches', function (Blueprint $t) {
            $t->dropConstrainedForeignId('undone_by');
            $t->dropColumn('undone_at');
        });
        Schema::table('sis_authority_submissions', fn (Blueprint $t) => $t->dropColumn(['skipped_rows', 'rejected_enrollment_ids']));
        Schema::table('sis_house_points', function (Blueprint $t) {
            $t->dropConstrainedForeignId('behaviour_record_id');
            $t->dropColumn('voided_at');
        });
        Schema::table('sis_behaviour_records', function (Blueprint $t) {
            $t->dropConstrainedForeignId('voided_by');
            $t->dropColumn(['voided_at', 'void_reason']);
        });
        Schema::table('sis_conference_events', fn (Blueprint $t) => $t->dropColumn(['cancelled_at', 'cancel_reason']));
        Schema::table('sis_document_requests', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reviewed_by');
            $t->dropColumn(['reviewed_at', 'review_note']);
        });
        Schema::dropIfExists('sis_pickup_releases');
        Schema::table('sis_safety_incidents', function (Blueprint $t) {
            $t->dropIndex(['school_id', 'status']);
            $t->dropConstrainedForeignId('closed_by');
            $t->dropColumn(['status', 'closed_at', 'close_note', 'escalated_at', 'escalation_acknowledged_at', 'parent_notified_at']);
        });
    }
};
