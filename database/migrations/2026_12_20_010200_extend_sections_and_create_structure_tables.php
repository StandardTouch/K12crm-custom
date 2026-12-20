<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): sections gain the SIS year, room and homeroom flag. Rooms, subjects, courses and class groups. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('name_en', 120);
            $table->string('name_ar', 120)->nullable();
            $table->boolean('is_core')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['school_id', 'code']);
        });

        Schema::create('sis_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('sis_subjects')->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->foreignId('curriculum_id')->nullable()->constrained('curricula')->nullOnDelete();
            $table->decimal('credits', 4, 2)->nullable();
            $table->boolean('is_mandatory')->default(true);
            $table->boolean('is_elective')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_class_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('sis_courses')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->foreignId('academic_year_id')->constrained('sis_academic_years')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_class_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_group_id')->constrained('sis_class_groups')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();
            $table->index(['class_group_id', 'starts_on']);
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->foreignId('academic_year_id')->nullable()->after('academic_year')->constrained('sis_academic_years')->nullOnDelete();
            $table->foreignId('room_id')->nullable()->after('teacher_id')->constrained('sis_rooms')->nullOnDelete();
            $table->boolean('is_homeroom')->default(true)->after('room_id');
        });
    }

    public function down(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('academic_year_id');
            $table->dropConstrainedForeignId('room_id');
            $table->dropColumn('is_homeroom');
        });
        Schema::dropIfExists('sis_class_group_members');
        Schema::dropIfExists('sis_class_groups');
        Schema::dropIfExists('sis_courses');
        Schema::dropIfExists('sis_subjects');
        Schema::dropIfExists('sis_rooms');
    }
};
