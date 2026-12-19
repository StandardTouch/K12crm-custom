<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set on replies the AI wrote, so staff can see them. They are labelled "AI" in the inbox.
        Schema::table('messages', function (Blueprint $t) {
            $t->boolean('ai_generated')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $t) {
            $t->dropColumn('ai_generated');
        });
    }
};
