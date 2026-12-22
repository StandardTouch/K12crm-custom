<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->date('due_on')->nullable()->after('comment');
            $table->timestamp('assigned_at')->nullable();
            $table->index(['school_id', 'reviewer_id'], 'reviews_school_reviewer_idx');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex('reviews_school_reviewer_idx');
            $table->dropColumn(['due_on', 'assigned_at']);
        });
    }
};
