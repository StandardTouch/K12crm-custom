<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS), lane A: bookable rooms and equipment, and the bookings made on them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_bookable_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->nullable()->constrained('sis_rooms')->nullOnDelete();
            $table->string('name', 80);
            $table->string('kind', 12)->default('room'); // room, equipment
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'campus_id']);
        });

        Schema::create('sis_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('resource_id')->constrained('sis_bookable_resources')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('period_id')->nullable()->constrained('sis_periods')->nullOnDelete();
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('purpose', 120)->nullable();
            $table->string('status', 12)->default('confirmed'); // confirmed, cancelled
            $table->timestamps();
            $table->index(['resource_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_bookings');
        Schema::dropIfExists('sis_bookable_resources');
    }
};
