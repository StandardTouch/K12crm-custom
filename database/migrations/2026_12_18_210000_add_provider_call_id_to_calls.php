<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('calls', function (Blueprint $t) {
            $t->string('provider_call_id', 120)->nullable()->unique();
            $t->unsignedInteger('duration_s')->nullable();
            $t->string('recording_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('calls', function (Blueprint $t) {
            $t->dropUnique(['provider_call_id']);
            $t->dropColumn(['provider_call_id', 'duration_s', 'recording_path']);
        });
    }
};
