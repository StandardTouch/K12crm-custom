<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS), lane A: a one-day cover or substitution for a timetable slot. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_cover_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('slot_id')->constrained('sis_timetable_slots')->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('absent_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cover_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 120)->nullable();
            $table->timestamps();
            $table->unique(['slot_id', 'date']);
            $table->index(['school_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_cover_assignments');
    }
};
