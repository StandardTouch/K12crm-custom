<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS-21): per-school API keys for the CRM-to-SIS API. Only a hash is stored. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sis_api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->char('key_hash', 64)->unique();
            $table->string('last_four', 4);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['school_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sis_api_keys');
    }
};
