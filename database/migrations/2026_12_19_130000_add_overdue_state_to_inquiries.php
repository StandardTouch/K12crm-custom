<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->string('overdue_level', 20)->nullable()->after('first_response_at');
            $table->timestamp('overdue_since')->nullable()->after('overdue_level');
        });
    }

    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropColumn(['overdue_level', 'overdue_since']);
        });
    }
};
