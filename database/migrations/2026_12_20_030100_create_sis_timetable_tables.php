<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS), lane A: timetable versions (draft, approved, published) and their slots. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_timetable_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('sis_academic_years')->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('status', 12)->default('draft'); // draft, approved, published, archived
            $table->unsignedTinyInteger('cycle_days')->default(5); // 5 = weekly, 6 to 10 = rotating
            $table->date('cycle_starts_on')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'campus_id', 'status']);
        });

        Schema::create('sis_timetable_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('version_id')->constrained('sis_timetable_versions')->cascadeOnDelete();
            $table->unsignedTinyInteger('day'); // 1..cycle_days
            $table->foreignId('period_id')->constrained('sis_periods')->cascadeOnDelete();
            $table->foreignId('class_group_id')->constrained('sis_class_groups')->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('sis_rooms')->nullOnDelete();
            $table->json('extra_room_ids')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_double')->default(false);
            $table->timestamps();
            $table->index(['version_id', 'day', 'period_id']);
            $table->index(['user_id', 'version_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_timetable_slots');
        Schema::dropIfExists('sis_timetable_versions');
    }
};
