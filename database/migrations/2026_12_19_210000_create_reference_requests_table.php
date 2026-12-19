<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('application_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('referee_name', 120);
            $t->string('referee_email', 190);
            $t->string('token_hash', 64)->unique();   // sha256 of the link token; the token itself is never stored
            $t->json('questions');                     // the questions as the referee saw them
            $t->json('answers')->nullable();
            $t->foreignId('letter_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $t->string('status', 20)->default('Sent'); // Sent, Submitted, Cancelled
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamps();
            $t->index(['school_id', 'application_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_requests');
    }
};
