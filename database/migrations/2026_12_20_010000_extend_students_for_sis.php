<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): the permanent student number and the SIS identity fields on students. Additive, nullable. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('student_no', 30)->nullable()->after('family_id');
            $table->string('first_name_ar')->nullable()->after('last_name');
            $table->string('last_name_ar')->nullable()->after('first_name_ar');
            $table->string('preferred_name')->nullable()->after('last_name_ar');
            $table->string('photo_path')->nullable()->after('preferred_name');
            $table->json('legacy_ids')->nullable()->after('photo_path');
            $table->string('id_type', 20)->nullable()->after('passport_no');
            $table->json('custom')->nullable()->after('id_type');
            $table->string('sis_status', 15)->nullable()->after('custom');
            $table->unique(['school_id', 'student_no'], 'students_school_student_no_unique');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique('students_school_student_no_unique');
            $table->dropColumn(['student_no', 'first_name_ar', 'last_name_ar', 'preferred_name', 'photo_path', 'legacy_ids', 'id_type', 'custom', 'sis_status']);
        });
    }
};
