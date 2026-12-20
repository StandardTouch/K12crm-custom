<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS), lane A: exam sessions, papers, candidate entries, invigilators and imported results. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_exam_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('sis_academic_years')->nullOnDelete();
            $table->string('name', 120);
            $table->string('kind', 12)->default('internal'); // internal, external
            $table->string('board', 40)->nullable(); // e.g. Cambridge, Pearson
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_exam_papers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('sis_exam_sessions')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('sis_subjects')->cascadeOnDelete();
            $table->string('name', 120)->nullable();
            $table->string('paper_code', 20)->nullable();
            $table->date('paper_date');
            $table->time('starts_at');
            $table->unsignedSmallInteger('duration_minutes');
            $table->json('room_ids')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['session_id', 'paper_date']);
        });

        Schema::create('sis_exam_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_id')->constrained('sis_exam_sessions')->cascadeOnDelete();
            $table->foreignId('paper_id')->constrained('sis_exam_papers')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('candidate_no', 30)->nullable();
            $table->json('accommodations')->nullable(); // extra_time_pct, separate_room, reader, scribe
            $table->foreignId('room_id')->nullable()->constrained('sis_rooms')->nullOnDelete();
            $table->unsignedSmallInteger('seat_no')->nullable();
            $table->timestamps();
            $table->unique(['paper_id', 'student_id']);
            $table->index(['session_id', 'student_id']);
        });

        Schema::create('sis_exam_invigilators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paper_id')->constrained('sis_exam_papers')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('sis_rooms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['paper_id', 'room_id', 'user_id']);
        });

        // Approved rows are what the gradebook (lane C) reads.
        Schema::create('sis_exam_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paper_id')->constrained('sis_exam_papers')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('candidate_no', 30)->nullable();
            $table->string('grade', 20)->nullable();
            $table->decimal('mark', 6, 2)->nullable();
            $table->string('status', 12)->default('imported'); // imported, approved
            $table->timestamp('imported_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['paper_id', 'student_id']);
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_exam_results');
        Schema::dropIfExists('sis_exam_invigilators');
        Schema::dropIfExists('sis_exam_entries');
        Schema::dropIfExists('sis_exam_papers');
        Schema::dropIfExists('sis_exam_sessions');
    }
};
