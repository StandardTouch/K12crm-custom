<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correction_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('application_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('note');
            $t->json('fields');                 // answer keys the parent may change
            $t->json('documents');              // document id => version when asked
            $t->json('previous_answers');       // the requested fields as they were
            $t->json('new_answers')->nullable(); // the requested fields as the parent sent them
            $t->string('status', 20)->default('Open'); // Open, Resubmitted
            $t->timestamp('resolved_at')->nullable();
            $t->timestamps();
            $t->index(['school_id', 'application_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correction_requests');
    }
};
