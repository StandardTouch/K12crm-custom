<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (SIS): the reason for a restricted guardian link, and the decisions taken in the shared-contact review
 * ("different people" is remembered so the pair is not listed again). Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sis_student_guardian', function (Blueprint $table) {
            $table->string('restricted_reason', 200)->nullable()->after('restricted');
        });

        Schema::create('sis_contact_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_a_id')->constrained('guardians')->cascadeOnDelete();
            $table->foreignId('guardian_b_id')->constrained('guardians')->cascadeOnDelete();
            $table->string('decision', 20); // different
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['school_id', 'guardian_a_id', 'guardian_b_id'], 'sis_contact_reviews_pair_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_contact_reviews');
        Schema::table('sis_student_guardian', function (Blueprint $table) {
            $table->dropColumn('restricted_reason');
        });
    }
};
