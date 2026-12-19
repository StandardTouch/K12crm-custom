<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $t) {
            // whatsapp, sms or email. Empty means: WhatsApp when there is a phone number, otherwise email.
            $t->string('preferred_channel', 10)->nullable()->after('preferred_language');
        });
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $t) {
            $t->dropColumn('preferred_channel');
        });
    }
};
