<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): leadership snapshots, inspection evidence, saved views and self-service document requests (SIS-31, 32, 39, 42). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_leadership_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->timestamp('taken_at');
            $table->json('payload');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'taken_at']);
        });

        Schema::create('sis_evidence_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('folder', 60);
            $table->string('kind', 20); // policy, evidence, deadline, acknowledgement
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->string('file_path')->nullable();
            $table->date('approved_on')->nullable();
            $table->string('approved_by', 120)->nullable();
            $table->date('due_on')->nullable();
            $table->unsignedTinyInteger('remind_days')->default(14);
            $table->string('status', 12)->default('open'); // open, submitted, acknowledged
            $table->text('acknowledgement')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'kind']);
        });

        Schema::create('sis_saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('scope', 20); // students, registrar
            $table->string('name', 100);
            $table->json('filters');
            $table->boolean('shared')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'scope']);
        });

        Schema::create('sis_document_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->nullable()->constrained('guardians')->nullOnDelete();
            $table->string('type', 30);
            $table->string('note', 500)->nullable();
            $table->string('status', 12)->default('requested'); // requested, approved, rejected, issued
            $table->string('reject_reason', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('issued_path')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_document_requests');
        Schema::dropIfExists('sis_saved_views');
        Schema::dropIfExists('sis_evidence_items');
        Schema::dropIfExists('sis_leadership_snapshots');
    }
};
