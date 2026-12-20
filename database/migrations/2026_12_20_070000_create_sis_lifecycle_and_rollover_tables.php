<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): lifecycle events (promote, withdraw, graduate...), and year-end rollover runs and items. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_lifecycle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('type', 20);
            $table->date('effective_on');
            $table->string('reason', 300)->nullable();
            $table->boolean('leaving_letter')->default(false);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('data')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'effective_on']);
        });

        Schema::create('sis_rollover_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_year_id')->constrained('sis_academic_years')->cascadeOnDelete();
            $table->foreignId('to_year_id')->constrained('sis_academic_years')->cascadeOnDelete();
            $table->string('status', 12)->default('preview'); // preview, applying, done, failed, cancelled
            $table->string('backup_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });

        Schema::create('sis_rollover_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('run_id')->constrained('sis_rollover_runs')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('sis_enrollments')->cascadeOnDelete();
            $table->string('proposed_action', 12);
            $table->string('chosen_action', 12);
            $table->string('reason', 300)->nullable();
            $table->foreignId('next_grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->foreignId('next_section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->string('status', 10)->default('pending'); // pending, applied, failed, skipped
            $table->text('error')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
            $table->unique(['run_id', 'student_id']);
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_rollover_items');
        Schema::dropIfExists('sis_rollover_runs');
        Schema::dropIfExists('sis_lifecycle_events');
    }
};
