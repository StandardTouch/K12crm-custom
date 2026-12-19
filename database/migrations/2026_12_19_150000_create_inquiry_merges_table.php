<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->foreignId('merged_into_id')->nullable()->after('assignee_id')->constrained('inquiries')->nullOnDelete();
        });

        Schema::create('inquiry_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('winner_id')->constrained('inquiries')->cascadeOnDelete();
            $table->foreignId('loser_id')->constrained('inquiries')->cascadeOnDelete();
            $table->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('moved');        // ids of activities, tasks, touchpoints and messages moved to the winner
            $table->json('before');       // winner's values before the merge, and the loser's old status
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_merges');
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_id');
        });
    }
};
