<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guardians', function (Blueprint $t) {
            $t->timestamp('portal_invited_at')->nullable()->after('password');
            $t->timestamp('portal_activated_at')->nullable()->after('portal_invited_at');
            $t->index('email');
        });
    }

    public function down(): void
    {
        Schema::table('guardians', function (Blueprint $t) {
            $t->dropIndex(['email']);
            $t->dropColumn(['portal_invited_at', 'portal_activated_at']);
        });
    }
};
