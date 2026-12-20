<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): who teaches or leads a section or class group, and from which date. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_staff_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->cascadeOnDelete();
            $table->foreignId('class_group_id')->nullable()->constrained('sis_class_groups')->cascadeOnDelete();
            $table->string('role', 20);
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('replaced_by')->nullable()->constrained('sis_staff_assignments')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'starts_on']);
            $table->index(['section_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_staff_assignments');
    }
};
