<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('failure_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // email, sms, whatsapp, ai, hermes
            $table->string('reason', 40)->nullable(); // no_credit, bad_key, rate_limited, provider_down, spend_cap, other
            $table->string('error', 255)->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['school_id', 'kind', 'created_at']);
        });

        Schema::create('system_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30); // email_failing, sms_failing, whatsapp_failing, ai_not_working, ai_credit_low, school_idle
            $table->string('status', 10)->default('open'); // open, closed
            $table->string('detail', 255)->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['school_id', 'type', 'status']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('last_login_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('last_login_at'));
        Schema::dropIfExists('system_alerts');
        Schema::dropIfExists('failure_events');
    }
};
