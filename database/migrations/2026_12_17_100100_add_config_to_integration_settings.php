<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_settings', fn (Blueprint $t) => $t->text('config')->nullable()); // encrypted json: tokens, phone number id, mailbox
    }

    public function down(): void
    {
        Schema::table('integration_settings', fn (Blueprint $t) => $t->dropColumn('config'));
    }
};
