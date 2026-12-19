<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $t) {
            $t->foreignId('rubric_id')->nullable()->after('reviewer_id')->constrained()->nullOnDelete();
            $t->decimal('percent', 5, 1)->nullable()->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $t) {
            $t->dropConstrainedForeignId('rubric_id');
            $t->dropColumn('percent');
        });
    }
};
