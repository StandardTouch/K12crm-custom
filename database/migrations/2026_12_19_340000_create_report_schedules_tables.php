<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('saved_report_id')->constrained()->cascadeOnDelete();
            $t->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $t->string('frequency', 10); // daily, weekly, monthly
            $t->unsignedTinyInteger('day_of_week')->nullable(); // 0 = Monday ... 6 = Sunday
            $t->unsignedTinyInteger('day_of_month')->nullable(); // 1 to 28, 29 to 31 are clamped to the month end
            $t->string('time_of_day', 5); // HH:MM in the school's time zone
            $t->string('format', 4); // csv, pdf
            $t->json('recipients'); // user ids in the school
            $t->boolean('is_active')->default(true);
            $t->timestamp('next_run_at')->nullable()->index();
            $t->timestamp('last_run_at')->nullable();
            $t->timestamps();
        });

        Schema::create('report_schedule_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('report_schedule_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->string('format', 4);
            $t->unsignedInteger('row_count')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_schedule_runs');
        Schema::dropIfExists('report_schedules');
    }
};
