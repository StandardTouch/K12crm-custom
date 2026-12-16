<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('ref_no', 20);
            $table->unique(['school_id', 'ref_no']);
            $table->foreignId('family_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('parent_name');
            $table->string('child_name');
            $table->date('child_dob')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('language', 5)->default('en');
            $table->string('source', 30)->default('website');
            $table->string('utm_campaign')->nullable();
            $table->string('status', 30)->default('New');
            $table->unsignedTinyInteger('score')->default(0);
            $table->string('lost_reason')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->string('message', 1000)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('ref_no', 20);
            $table->unique(['school_id', 'ref_no']);
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('form_id')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('academic_year');
            $table->string('stage', 40)->default('Application Started');
            $table->json('answers')->nullable();
            $table->json('checklist')->nullable();
            $table->string('decision_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['school_id', 'student_id', 'academic_year', 'campus_id'], 'applications_unique_intake');
        });

        Schema::create('application_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_stage', 40)->nullable();
            $table->string('to_stage', 40);
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        Schema::create('application_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('audience', 40); // parent, admissions_officer, academic_reviewer, finance_officer, etc.
            $table->string('status', 20)->default('draft'); // draft, published
            $table->unsignedInteger('version')->default(1);
            $table->json('schema');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20); // call, note, email, whatsapp, sms, visit, system
            $table->string('body', 1000);
            $table->string('outcome')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_confidential')->default(false);
            $table->boolean('requires_expiry')->default(false);
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_type_id')->constrained()->cascadeOnDelete();
            $table->string('file_name');
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 20)->default('Pending'); // Pending, Verified, Rejected, Expired
            $table->string('reason')->nullable();
            $table->date('expires_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // tour, interview, assessment, open_day
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('title');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->string('status', 20)->default('Booked'); // Booked, Attended, Cancelled, No-show
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->json('scores');
            $table->unsignedTinyInteger('total')->default(0);
            $table->string('recommendation', 20)->nullable();
            $table->string('comment', 1000)->nullable();
            $table->timestamps();
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('Draft'); // Draft, Pending approval, Sent, Accepted, Declined, Expired
            $table->text('body_en');
            $table->text('body_ar');
            $table->date('expires_on')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('seat_capacities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('academic_year');
            $table->unsignedSmallInteger('max_seats');
            $table->unsignedSmallInteger('enrolled')->default(0);
            $table->unique(['school_id', 'campus_id', 'grade_id', 'academic_year'], 'seat_capacity_unique');
            $table->timestamps();
        });

        Schema::create('seat_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_capacity_id')->constrained()->cascadeOnDelete();
            $table->timestamp('expires_at');
            $table->string('status', 20)->default('Active'); // Active, Released, Expired, Converted
            $table->timestamps();
        });

        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('seat_capacity_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('status', 20)->default('Waiting'); // Waiting, Offered, Removed
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['waitlist_entries', 'seat_reservations', 'seat_capacities', 'offers', 'reviews', 'appointments', 'documents', 'document_types', 'tasks', 'activities', 'application_forms', 'application_status_histories', 'applications', 'inquiries'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
