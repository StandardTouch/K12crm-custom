<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase 5 (SIS) lane C: report cards, their revisions and comments, report templates, and issued documents
// (transcripts and school letters). Authority-issued documents are recorded here too, with no PDF.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_report_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->foreignId('curriculum_id')->nullable()->constrained('curricula')->nullOnDelete();
            $table->string('layout', 20)->default('british');
            $table->json('sections')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });

        Schema::create('sis_report_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('grading_period_id')->nullable()->constrained('sis_grading_periods')->cascadeOnDelete();
            $table->foreignId('term_id')->nullable()->constrained('sis_terms')->cascadeOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('sis_report_templates')->nullOnDelete();
            $table->string('status', 12)->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->json('data')->nullable();
            $table->string('pdf_path', 255)->nullable();
            $table->string('return_note', 255)->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['student_id', 'grading_period_id'], 'sis_report_cards_unique');
        });

        Schema::create('sis_report_card_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_card_id')->constrained('sis_report_cards')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('status', 12);
            $table->json('data')->nullable();
            $table->string('pdf_path', 255)->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sis_report_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('report_card_id')->constrained('sis_report_cards')->cascadeOnDelete();
            // Null class group is the homeroom comment.
            $table->foreignId('class_group_id')->nullable()->constrained('sis_class_groups')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body_en')->nullable();
            $table->text('body_ar')->nullable();
            $table->string('effort', 20)->nullable();
            $table->string('source', 10)->default('manual');
            $table->timestamps();
            $table->unique(['report_card_id', 'class_group_id'], 'sis_report_comments_unique');
        });

        Schema::create('sis_issued_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('issuer_type', 10)->default('school');
            $table->string('authority_ref', 120)->nullable();
            $table->string('number', 40);
            $table->string('pdf_path', 255)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason', 255)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['school_id', 'number'], 'sis_issued_documents_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_issued_documents');
        Schema::dropIfExists('sis_report_comments');
        Schema::dropIfExists('sis_report_card_revisions');
        Schema::dropIfExists('sis_report_cards');
        Schema::dropIfExists('sis_report_templates');
    }
};
