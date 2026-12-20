<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): medical alerts, pickup people, escalation contacts and the restricted incident log (SIS-16). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_medical_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('severity', 10)->default('medium'); // low, medium, high, critical
            $table->string('condition', 200);
            $table->text('instructions_en')->nullable();
            $table->text('instructions_ar')->nullable();
            $table->string('medication', 200)->nullable();
            $table->string('visible_to', 20)->default('all_staff'); // all_staff, teachers, medical_only
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'active']);
        });

        Schema::create('sis_pickup_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('relation', 40)->nullable();
            $table->text('id_number')->nullable(); // encrypted in the model, masked on screen
            $table->string('phone', 30)->nullable();
            $table->string('photo_path')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'student_id']);
        });

        Schema::create('sis_escalation_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 20); // medical, safeguarding, fire, general
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('phone', 30)->nullable();
            $table->timestamps();
            $table->index(['school_id', 'campus_id', 'type']);
        });

        Schema::create('sis_safety_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->dateTime('occurred_at');
            $table->string('type', 30); // injury, illness, behaviour, safeguarding, other
            $table->text('description');
            $table->text('actions')->nullable();
            $table->boolean('restricted')->default(false);
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('escalated_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_safety_incidents');
        Schema::dropIfExists('sis_escalation_contacts');
        Schema::dropIfExists('sis_pickup_people');
        Schema::dropIfExists('sis_medical_alerts');
    }
};
