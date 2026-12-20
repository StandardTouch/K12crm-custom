<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase 5 (SIS) lane C: progression. Subject choice windows with capacity, course prerequisites, graduation
// requirements, per-student targets and interventions.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_subject_windows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('sis_academic_years')->cascadeOnDelete();
            $table->string('name', 120);
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->string('audience', 10)->default('both');
            $table->date('opens_on');
            $table->date('closes_on');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_subject_window_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('window_id')->constrained('sis_subject_windows')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('sis_courses')->cascadeOnDelete();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->timestamps();
            $table->unique(['window_id', 'course_id']);
        });

        Schema::create('sis_subject_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('window_id')->constrained('sis_subject_windows')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('sis_courses')->cascadeOnDelete();
            $table->string('status', 12)->default('chosen');
            $table->foreignId('chosen_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('chosen_by_guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->timestamp('chosen_at')->nullable();
            $table->timestamps();
            $table->unique(['window_id', 'student_id', 'course_id'], 'sis_subject_choices_unique');
        });

        Schema::create('sis_course_prerequisites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('sis_courses')->cascadeOnDelete();
            $table->foreignId('requires_course_id')->constrained('sis_courses')->cascadeOnDelete();
            $table->decimal('min_percent', 5, 2)->default(50);
            $table->timestamps();
            $table->unique(['course_id', 'requires_course_id']);
        });

        Schema::create('sis_graduation_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('curriculum_id')->nullable()->constrained('curricula')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('sis_subjects')->cascadeOnDelete();
            $table->string('area', 60);
            $table->decimal('credits_required', 6, 2);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_student_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('sis_subjects')->cascadeOnDelete();
            $table->foreignId('grading_period_id')->nullable()->constrained('sis_grading_periods')->cascadeOnDelete();
            $table->decimal('target_percent', 5, 2);
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sis_interventions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('sis_subjects')->nullOnDelete();
            $table->string('title', 120);
            $table->text('plan')->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('status', 12)->default('planned');
            $table->text('outcome')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_interventions');
        Schema::dropIfExists('sis_student_targets');
        Schema::dropIfExists('sis_graduation_requirements');
        Schema::dropIfExists('sis_course_prerequisites');
        Schema::dropIfExists('sis_subject_choices');
        Schema::dropIfExists('sis_subject_window_options');
        Schema::dropIfExists('sis_subject_windows');
    }
};
