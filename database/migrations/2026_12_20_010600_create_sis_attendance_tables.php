<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): attendance codes per school, registers per section (or class group) and day, and marks. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_attendance_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('code', 5);
            $table->string('label_en', 60);
            $table->string('label_ar', 60);
            $table->string('category', 20);
            $table->boolean('counts_present')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['school_id', 'code']);
        });

        Schema::create('sis_attendance_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->cascadeOnDelete();
            $table->foreignId('class_group_id')->nullable()->constrained('sis_class_groups')->cascadeOnDelete();
            $table->date('date');
            $table->string('session', 10)->default('day');
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->string('status', 10)->default('open');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['section_id', 'class_group_id', 'date', 'session'], 'sis_registers_unique');
        });

        Schema::create('sis_attendance_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('register_id')->constrained('sis_attendance_registers')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('code_id')->constrained('sis_attendance_codes')->cascadeOnDelete();
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->string('reason', 120)->nullable();
            $table->timestamps();
            $table->unique(['register_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_attendance_marks');
        Schema::dropIfExists('sis_attendance_registers');
        Schema::dropIfExists('sis_attendance_codes');
    }
};
