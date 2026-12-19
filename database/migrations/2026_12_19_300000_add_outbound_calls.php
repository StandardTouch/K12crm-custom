<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calls', function (Blueprint $t) {
            $t->string('direction', 3)->default('in')->after('outcome'); // in, out
            $t->foreignId('dialed_by_id')->nullable()->after('direction')->constrained('users')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('telephony_agent', 40)->nullable(); // the agent or extension id in the phone system
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('telephony_agent');
        });

        Schema::table('calls', function (Blueprint $t) {
            $t->dropConstrainedForeignId('dialed_by_id');
            $t->dropColumn('direction');
        });
    }
};
