<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): fee snapshots (what was shown and when) and manual payment verifications (SIS-17). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_fee_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('source', 12); // crm, erpnext
            $table->json('payload');
            $table->timestamp('fetched_at');
            $table->timestamps();
            $table->index(['school_id', 'student_id', 'fetched_at']);
        });

        Schema::create('sis_fee_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('reference', 120);
            $table->bigInteger('amount_minor')->default(0);
            $table->string('note', 500)->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at');
            $table->timestamps();
            $table->index(['school_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_fee_verifications');
        Schema::dropIfExists('sis_fee_snapshots');
    }
};
