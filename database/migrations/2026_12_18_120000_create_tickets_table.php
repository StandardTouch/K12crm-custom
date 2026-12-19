<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('ref_no', 20);
            $t->unique(['school_id', 'ref_no']);
            $t->foreignId('family_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('subject', 160);
            $t->string('category', 30)->default('general'); // general, documents, fees, admissions, transport, other
            $t->string('priority', 10)->default('normal');  // urgent, normal, low
            $t->string('channel', 15)->default('portal');   // portal, email, whatsapp, staff
            $t->string('status', 20)->default('Open');      // Open, Waiting on parent, Resolved, Closed
            $t->timestamp('sla_due_at')->nullable();
            $t->timestamp('first_response_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->boolean('sla_breached')->default(false);
            $t->timestamp('survey_sent_at')->nullable();
            $t->timestamps();
            $t->index(['school_id', 'status']);
            $t->index(['school_id', 'sla_due_at']);
        });

        Schema::create('ticket_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->string('author_type', 10); // staff, parent
            $t->unsignedBigInteger('author_id')->nullable();
            $t->text('body');
            $t->timestamps();
        });

        Schema::create('ticket_surveys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('rating');
            $t->string('comment', 500)->nullable();
            $t->timestamps();
            $t->unique(['school_id', 'ticket_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_surveys');
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
    }
};
