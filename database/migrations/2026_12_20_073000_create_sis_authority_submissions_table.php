<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): what was sent to a government authority, its reference and outcome, and how a rejection was reconciled. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_authority_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->string('authority', 20);
            $table->string('format_version', 40)->default('unverified');
            $table->string('file_path')->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->json('enrollment_ids');
            $table->timestamp('submitted_at')->nullable();
            $table->string('ref', 120)->nullable();
            $table->string('status', 20)->default('pending'); // pending, accepted, rejected, needs_correction
            $table->text('outcome')->nullable();
            $table->text('discrepancy')->nullable();
            $table->text('reconciliation_note')->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reconciled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_authority_submissions');
    }
};
