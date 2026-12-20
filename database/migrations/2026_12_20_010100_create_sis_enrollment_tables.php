<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): family links per child, enrollments and section placements. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_student_guardian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->string('relationship', 30)->default('Parent');
            $table->boolean('can_view')->default(true);
            $table->boolean('can_pickup')->default(true);
            $table->boolean('is_emergency')->default(false);
            $table->boolean('receives_reports')->default(true);
            $table->boolean('restricted')->default(false);
            $table->unsignedTinyInteger('priority')->default(1);
            $table->timestamps();
            $table->unique(['student_id', 'guardian_id']);
        });

        Schema::create('sis_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('sis_academic_years')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->string('status', 15)->default('active');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('source', 10)->default('crm');
            $table->foreignId('application_id')->nullable()->unique()->constrained('applications')->nullOnDelete();
            $table->string('authority_status', 20)->nullable();
            $table->string('authority_ref')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'student_id']);
        });

        Schema::create('sis_section_placements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->constrained('sis_enrollments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'section_id', 'starts_on']);
            $table->index(['student_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_section_placements');
        Schema::dropIfExists('sis_enrollments');
        Schema::dropIfExists('sis_student_guardian');
    }
};
