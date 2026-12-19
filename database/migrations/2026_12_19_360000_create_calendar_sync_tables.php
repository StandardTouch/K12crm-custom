<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('provider', 20); // google, microsoft
            $t->string('account_email')->nullable();
            $t->text('access_token')->nullable();  // encrypted
            $t->text('refresh_token')->nullable(); // encrypted
            $t->dateTime('expires_at')->nullable();
            $t->string('calendar_id', 190)->nullable();
            $t->text('cursor')->nullable(); // Microsoft delta link
            $t->string('subscription_id', 190)->nullable()->index();
            $t->dateTime('subscription_expires_at')->nullable();
            $t->string('status', 20)->default('Connected'); // Connected, Needs reconnect
            $t->text('last_error')->nullable();
            $t->dateTime('last_synced_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'provider']);
        });

        Schema::create('calendar_event_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('calendar_connection_id')->constrained()->cascadeOnDelete();
            $t->string('external_id', 255);
            $t->string('fingerprint', 40)->nullable();
            $t->timestamps();
            $t->unique(['calendar_connection_id', 'external_id'], 'cal_links_conn_ext_unique');
            $t->unique(['appointment_id', 'calendar_connection_id'], 'cal_links_appt_conn_unique');
        });

        Schema::create('calendar_busy_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('calendar_connection_id')->constrained()->cascadeOnDelete();
            $t->string('external_id', 255);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->timestamps();
            $t->unique(['calendar_connection_id', 'external_id'], 'cal_busy_conn_ext_unique');
            $t->index(['calendar_connection_id', 'starts_at'], 'cal_busy_conn_start_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_busy_blocks');
        Schema::dropIfExists('calendar_event_links');
        Schema::dropIfExists('calendar_connections');
    }
};
