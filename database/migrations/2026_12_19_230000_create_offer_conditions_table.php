<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_conditions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $t->string('text_en', 500);
            $t->string('text_ar', 500)->nullable();
            $t->date('due_on')->nullable();
            $t->timestamp('met_at')->nullable();
            $t->foreignId('met_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('evidence_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $t->text('override_reason')->nullable();
            $t->foreignId('overridden_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_conditions');
    }
};
