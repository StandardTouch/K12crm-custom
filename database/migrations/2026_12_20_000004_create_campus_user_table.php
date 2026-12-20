<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): staff who are bound to specific campuses. No row for a user means all campuses. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campus_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['campus_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campus_user');
    }
};
