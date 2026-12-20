<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): student portal logins (one per student). The username is the student number. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_student_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('username', 30);
            $table->string('password');
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->unique(['school_id', 'username']);
            $table->unique('student_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_student_accounts');
    }
};
