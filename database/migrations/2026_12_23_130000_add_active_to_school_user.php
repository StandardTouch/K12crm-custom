<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('school_user', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('away_from_assignment');
            $table->timestamp('deactivated_at')->nullable()->after('active');
            $table->foreignId('deactivated_by')->nullable()->after('deactivated_at')
                ->constrained('users')->nullOnDelete();
            $table->index(['school_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::table('school_user', function (Blueprint $table) {
            $table->dropForeign(['deactivated_by']);
            $table->dropIndex(['school_id', 'active']);
            $table->dropColumn(['active', 'deactivated_at', 'deactivated_by']);
        });
    }
};
