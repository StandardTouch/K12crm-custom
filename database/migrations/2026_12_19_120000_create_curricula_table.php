<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curricula', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->string('name_en', 120);
            $table->string('name_ar', 120)->nullable();
            // Age cut-off: a child's age is counted on this date of the academic year's start year.
            $table->unsignedTinyInteger('cutoff_month')->default(9);
            $table->unsignedTinyInteger('cutoff_day')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'key']);
        });

        Schema::table('grades', function (Blueprint $table) {
            $table->foreignId('curriculum_id')->nullable()->after('school_id')->constrained('curricula')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('grades', fn (Blueprint $t) => $t->dropConstrainedForeignId('curriculum_id'));
        Schema::dropIfExists('curricula');
    }
};
