<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): grading schemes. A row with locked_at set is in use, so an edit makes a new version row. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_grading_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('curriculum_id')->nullable()->constrained('curricula')->nullOnDelete();
            $table->foreignId('academic_year_id')->nullable()->constrained('sis_academic_years')->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('sis_grading_schemes')->nullOnDelete();
            $table->string('name', 120);
            $table->string('preset', 40)->nullable();
            $table->string('type', 12); // percent, letter, points, standards, rubric
            $table->json('bands');
            $table->unsignedTinyInteger('rounding_decimals')->default(0);
            $table->string('rounding_mode', 12)->default('half_up'); // half_up, half_down
            $table->decimal('pass_mark', 5, 2)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('locked_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_grading_schemes');
    }
};
