<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): academic years, their terms, and the grading periods inside each term. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_academic_years', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 60);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 10)->default('draft');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['school_id', 'campus_id', 'name']);
        });

        Schema::create('sis_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_year_id')->constrained('sis_academic_years')->cascadeOnDelete();
            $table->string('name', 60);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_grading_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('sis_terms')->cascadeOnDelete();
            $table->string('name', 60);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_grading_periods');
        Schema::dropIfExists('sis_terms');
        Schema::dropIfExists('sis_academic_years');
    }
};
