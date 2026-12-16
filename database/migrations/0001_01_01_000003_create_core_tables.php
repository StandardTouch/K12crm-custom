<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('education_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('education_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('city');
            $table->string('country', 2);
            $table->string('currency', 3);
            $table->unsignedSmallInteger('vat_basis_points')->default(0);
            $table->string('timezone')->default('Asia/Dubai');
            $table->string('default_locale', 5)->default('en');
            $table->string('theme')->default('standard');
            $table->string('logo_path')->nullable();
            $table->string('tagline')->nullable();
            $table->string('academic_year')->default('2027-2028');
            $table->json('settings')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order');
            $table->unsignedTinyInteger('min_age')->default(3);
            $table->unsignedTinyInteger('max_age')->default(18);
            $table->timestamps();
        });

        Schema::create('school_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unique(['school_id', 'user_id']);
            $table->timestamps();
        });

        Schema::create('sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->unsignedInteger('last_value')->default(0);
            $table->unique(['school_id', 'type']);
        });

        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('primary_phone', 30)->nullable();
            $table->string('primary_email')->nullable();
            $table->string('preferred_language', 5)->default('en');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('relationship', 30)->default('Parent');
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();
            $table->boolean('is_primary')->default(false);
            $table->boolean('can_view')->default(true);
            $table->boolean('can_pay')->default(true);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->string('first_name');
            $table->string('last_name');
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 10)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->text('national_id')->nullable(); // encrypted cast
            $table->text('passport_no')->nullable(); // encrypted cast
            $table->string('previous_school')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sensitive_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->string('field', 40);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sensitive_access_logs', 'students', 'guardians', 'families', 'sequences', 'school_user', 'grades', 'campuses', 'schools', 'education_groups'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
