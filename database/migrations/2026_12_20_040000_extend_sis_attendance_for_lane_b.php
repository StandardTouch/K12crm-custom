<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (SIS), lane B: per-period registers, register versions for offline sync, overdue flags,
 * amendment history, follow-up marks on unexplained absences, guardian absence requests, and the
 * database notifications table used by overdue register alerts (created only if the app has none).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sis_attendance_registers', function (Blueprint $table) {
            $table->foreignId('period_id')->nullable()->after('session')->constrained('sis_periods')->nullOnDelete();
            $table->unsignedInteger('version')->default(0)->after('status');
            $table->timestamp('overdue_flagged_at')->nullable()->after('version');
        });

        Schema::table('sis_attendance_codes', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('counts_present');
        });

        Schema::table('sis_attendance_marks', function (Blueprint $table) {
            $table->timestamp('followed_up_at')->nullable();
            $table->foreignId('followed_up_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('follow_up_note', 255)->nullable();
        });

        Schema::create('sis_attendance_mark_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mark_id')->constrained('sis_attendance_marks')->cascadeOnDelete();
            $table->foreignId('old_code_id')->nullable()->constrained('sis_attendance_codes')->nullOnDelete();
            $table->foreignId('new_code_id')->constrained('sis_attendance_codes')->cascadeOnDelete();
            $table->string('reason', 255);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['school_id', 'mark_id']);
        });

        Schema::create('sis_absence_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->date('date_from');
            $table->date('date_to');
            $table->string('sessions', 10)->default('all'); // all, am, pm
            $table->string('reason', 40);
            $table->string('note', 500)->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('status', 10)->default('pending'); // pending, approved, rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'date_from']);
        });

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_absence_requests');
        Schema::dropIfExists('sis_attendance_mark_changes');

        Schema::table('sis_attendance_marks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('followed_up_by');
            $table->dropColumn(['followed_up_at', 'follow_up_note']);
        });

        Schema::table('sis_attendance_registers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('period_id');
            $table->dropColumn(['version', 'overdue_flagged_at']);
        });

        Schema::table('sis_attendance_codes', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
