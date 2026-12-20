<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): resumable imports. A batch is one uploaded file of one type; rows keep their outcome per row. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('file_name', 200);
            $table->string('file_path');
            $table->string('date_format', 10)->default('dmy');
            $table->json('mapping')->nullable();
            $table->string('status', 12)->default('draft'); // draft, mapped, previewed, importing, done, failed
            $table->unsignedInteger('row_count')->default(0);
            $table->json('totals')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['school_id', 'type']);
        });

        Schema::create('sis_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained('sis_import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('row_hash', 64);
            // pending (previewed), ok (imported), error, skipped (already imported or left out), duplicate (needs a choice)
            $table->string('status', 10)->default('pending');
            $table->string('choice', 10)->nullable(); // create, skip (for duplicates)
            $table->json('data')->nullable();
            $table->json('candidates')->nullable();
            $table->json('created_ids')->nullable();
            $table->json('errors')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'row_hash']);
            $table->index(['batch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_import_rows');
        Schema::dropIfExists('sis_import_batches');
    }
};
