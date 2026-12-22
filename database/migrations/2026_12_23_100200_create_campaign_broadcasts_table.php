<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('marketing_campaign_id')->constrained('marketing_campaigns')->cascadeOnDelete();
            $table->foreignId('audience_id')->nullable()->constrained('audiences')->nullOnDelete();
            $table->string('source', 40)->nullable();
            $table->text('body');
            $table->string('status', 15)->default('scheduled'); // scheduled, sending, done, cancelled
            $table->string('note', 120)->nullable(); // why it was cancelled
            $table->timestamp('send_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            foreach (['recipients', 'sent', 'not_sent', 'already_sent', 'skipped_opt_out', 'skipped_no_contact'] as $column) {
                $table->unsignedInteger($column)->default(0);
            }
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'status', 'send_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_broadcasts');
    }
};
