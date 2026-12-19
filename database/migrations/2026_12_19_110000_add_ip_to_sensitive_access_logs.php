<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sensitive_access_logs', function (Blueprint $table) {
            $table->string('ip', 45)->nullable()->after('field');
            $table->index(['school_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sensitive_access_logs', function (Blueprint $table) {
            $table->dropIndex(['school_id', 'created_at']);
            $table->dropColumn('ip');
        });
    }
};
