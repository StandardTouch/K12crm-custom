<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): EY journal (SIS-33), portfolio (SIS-34), houses (SIS-35), achievements (SIS-36), digital IDs (SIS-38). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('observed_on');
            $table->string('milestone', 120)->nullable();
            $table->text('observation');
            $table->string('photo_path')->nullable();
            $table->string('status', 10)->default('draft'); // draft, approved
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'status']);
        });

        Schema::create('sis_portfolio_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('reflection')->nullable();
            $table->string('file_path')->nullable();
            $table->string('status', 10)->default('submitted'); // submitted, approved
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'status']);
        });

        Schema::create('sis_houses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('color', 9)->default('#6b21a8');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['school_id', 'name']);
        });

        Schema::create('sis_house_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('house_id')->constrained('sis_houses')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->timestamps();
            $table->unique('student_id');
        });

        Schema::create('sis_house_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('house_id')->constrained('sis_houses')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->smallInteger('points');
            $table->string('reason', 200);
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('awarded_on');
            $table->timestamps();
            $table->index(['school_id', 'house_id', 'awarded_on']);
        });

        Schema::create('sis_house_competitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
        });

        Schema::create('sis_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('kind', 20); // award, club, sport, volunteer, participation
            $table->string('title', 160);
            $table->string('organisation', 160)->nullable();
            $table->date('occurred_on')->nullable();
            $table->decimal('hours', 6, 1)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'student_id']);
        });

        Schema::create('sis_digital_ids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('holder_type', 10); // student, staff
            $table->unsignedBigInteger('holder_id');
            $table->unsignedInteger('version');
            $table->string('token', 64)->unique();
            $table->string('status', 10)->default('active'); // active, revoked
            $table->dateTime('issued_at');
            $table->dateTime('revoked_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'holder_type', 'holder_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_digital_ids');
        Schema::dropIfExists('sis_achievements');
        Schema::dropIfExists('sis_house_competitions');
        Schema::dropIfExists('sis_house_points');
        Schema::dropIfExists('sis_house_members');
        Schema::dropIfExists('sis_houses');
        Schema::dropIfExists('sis_portfolio_items');
        Schema::dropIfExists('sis_journal_entries');
    }
};
