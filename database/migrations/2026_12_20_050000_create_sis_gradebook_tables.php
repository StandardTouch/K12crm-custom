<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase 5 (SIS) lane C: gradebook. Assessments, scores, score history, period locks, computed term results,
// and correction requests made after a period is locked.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_group_id')->constrained('sis_class_groups')->cascadeOnDelete();
            $table->foreignId('grading_period_id')->constrained('sis_grading_periods')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('category', 40)->nullable();
            $table->decimal('weight', 6, 2)->default(0);
            $table->decimal('max_score', 8, 2)->default(100);
            $table->date('due_on')->nullable();
            $table->foreignId('grading_scheme_id')->nullable()->constrained('sis_grading_schemes')->nullOnDelete();
            $table->boolean('allow_over_max')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['class_group_id', 'grading_period_id'], 'sis_assessments_group_period');
        });

        Schema::create('sis_assessment_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_id')->constrained('sis_assessments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('score', 8, 2)->nullable();
            $table->string('status', 12)->default('scored');
            $table->text('comment')->nullable();
            $table->json('rubric')->nullable();
            $table->foreignId('retake_of')->nullable()->constrained('sis_assessment_scores')->nullOnDelete();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['assessment_id', 'student_id']);
        });

        Schema::create('sis_score_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('score_id')->constrained('sis_assessment_scores')->cascadeOnDelete();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sis_period_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            // Null class_group_id locks the period for every class group in the school.
            $table->foreignId('class_group_id')->nullable()->constrained('sis_class_groups')->cascadeOnDelete();
            $table->foreignId('grading_period_id')->constrained('sis_grading_periods')->cascadeOnDelete();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at');
            $table->string('reason', 255)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['grading_period_id', 'class_group_id'], 'sis_period_locks_lookup');
        });

        Schema::create('sis_term_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_group_id')->constrained('sis_class_groups')->cascadeOnDelete();
            $table->foreignId('grading_period_id')->constrained('sis_grading_periods')->cascadeOnDelete();
            $table->decimal('percent', 6, 2)->nullable();
            $table->string('band', 60)->nullable();
            $table->decimal('points', 6, 2)->nullable();
            $table->string('rule_version', 120);
            $table->timestamp('computed_at');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['student_id', 'class_group_id', 'grading_period_id'], 'sis_term_results_unique');
        });

        Schema::create('sis_score_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('score_id')->constrained('sis_assessment_scores')->cascadeOnDelete();
            $table->foreignId('assessment_id')->constrained('sis_assessments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('old_value', 8, 2)->nullable();
            $table->decimal('new_value', 8, 2)->nullable();
            $table->string('old_status', 12)->nullable();
            $table->string('new_status', 12)->default('scored');
            $table->text('reason');
            $table->string('status', 12)->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_score_corrections');
        Schema::dropIfExists('sis_term_results');
        Schema::dropIfExists('sis_period_locks');
        Schema::dropIfExists('sis_score_changes');
        Schema::dropIfExists('sis_assessment_scores');
        Schema::dropIfExists('sis_assessments');
    }
};
