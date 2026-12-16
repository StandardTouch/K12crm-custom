<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_actions', fn (Blueprint $t) => $t->decimal('cost', 10, 6)->nullable()->after('model'));
    }

    public function down(): void
    {
        Schema::table('ai_actions', fn (Blueprint $t) => $t->dropColumn('cost'));
    }
};
