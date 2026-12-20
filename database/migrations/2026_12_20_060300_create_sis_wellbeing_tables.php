<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): behaviour (SIS-27), learning support plans (SIS-26), safeguarding (SIS-28), clinic (SIS-29). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_behaviour_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('kind', 20); // incident, commendation, intervention, family_contact, referral
            $table->date('occurred_on');
            $table->smallInteger('points')->default(0);
            $table->text('description');
            $table->text('actions')->nullable();
            $table->boolean('family_contacted')->default(false);
            $table->string('contact_channel', 20)->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'occurred_on']);
        });

        Schema::create('sis_support_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status', 10)->default('active'); // active, closed
            $table->text('needs')->nullable();
            $table->text('accommodations')->nullable(); // visible to teachers
            $table->json('goals')->nullable(); // [{goal, target, progress}]
            $table->text('schedule')->nullable();
            $table->date('review_on')->nullable();
            $table->text('outcomes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'status']);
        });

        Schema::create('sis_support_plan_access', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('sis_support_plans')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['plan_id', 'user_id']);
        });

        Schema::create('sis_safeguarding_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('ref_no', 30);
            $table->string('category', 30);
            $table->string('status', 10)->default('open'); // open, closed
            $table->date('opened_on');
            $table->foreignId('lead_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('summary')->nullable();
            $table->date('closed_on')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'ref_no']);
        });

        Schema::create('sis_safeguarding_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('sis_safeguarding_cases')->cascadeOnDelete();
            $table->string('kind', 20); // timeline, disclosure, referral, review
            $table->dateTime('occurred_at');
            $table->text('body');
            $table->date('review_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sis_clinic_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->dateTime('visited_at');
            $table->string('reason', 200);
            $table->text('treatment')->nullable();
            $table->string('medication_given', 200)->nullable();
            $table->boolean('sent_home')->default(false);
            $table->foreignId('nurse_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('guardian_notified_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'visited_at']);
        });

        Schema::create('sis_medication_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->string('medication', 200);
            $table->string('dose', 100)->nullable();
            $table->date('signed_on');
            $table->date('valid_until')->nullable();
            $table->timestamps();
        });

        Schema::create('sis_immunizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('vaccine', 100);
            $table->date('given_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('notes', 200)->nullable();
            $table->timestamps();
            $table->index(['school_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_immunizations');
        Schema::dropIfExists('sis_medication_permissions');
        Schema::dropIfExists('sis_clinic_visits');
        Schema::dropIfExists('sis_safeguarding_entries');
        Schema::dropIfExists('sis_safeguarding_cases');
        Schema::dropIfExists('sis_support_plan_access');
        Schema::dropIfExists('sis_support_plans');
        Schema::dropIfExists('sis_behaviour_records');
    }
};
