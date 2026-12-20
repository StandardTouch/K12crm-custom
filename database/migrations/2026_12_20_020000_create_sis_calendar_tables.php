<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): bell schedules with their periods, and calendar days (holidays, half days, exams, events). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_bell_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name_en', 80);
            $table->string('name_ar', 80)->nullable();
            $table->string('kind', 12)->default('normal'); // normal, ramadan, exam, half_day
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'is_default']);
        });

        Schema::create('sis_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bell_schedule_id')->constrained('sis_bell_schedules')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('name_ar', 60)->nullable();
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_break')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_calendar_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('sis_academic_years')->cascadeOnDelete();
            // null campus = the whole school. MariaDB lets several NULL campus rows share a date, so the service checks.
            $table->foreignId('campus_id')->nullable()->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('type', 12); // school, holiday, half_day, exam, event
            $table->string('name_en', 120)->nullable();
            $table->string('name_ar', 120)->nullable();
            $table->foreignId('bell_schedule_id')->nullable()->constrained('sis_bell_schedules')->nullOnDelete();
            $table->string('verify_note', 30)->nullable(); // check_with_school, approx
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['academic_year_id', 'campus_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_calendar_days');
        Schema::dropIfExists('sis_periods');
        Schema::dropIfExists('sis_bell_schedules');
    }
};
