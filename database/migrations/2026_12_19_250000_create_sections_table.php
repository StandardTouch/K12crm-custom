<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $t->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('academic_year');
            $t->string('name', 40);
            $t->unsignedSmallInteger('max_seats');
            $t->unsignedSmallInteger('enrolled')->default(0);
            $t->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['school_id', 'campus_id', 'grade_id', 'academic_year', 'name'], 'sections_unique');
        });

        Schema::table('applications', function (Blueprint $t) {
            $t->foreignId('section_id')->nullable()->after('grade_id')->constrained('sections')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $t) {
            $t->dropConstrainedForeignId('section_id');
        });
        Schema::dropIfExists('sections');
    }
};
