<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignment_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            // Empty fields match any lead.
            $table->foreignId('campus_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $table->string('language', 5)->nullable();
            $table->string('source', 40)->nullable();
            $table->json('officer_ids');
            $table->timestamps();
            $table->index(['school_id', 'priority']);
        });

        Schema::table('school_user', function (Blueprint $table) {
            $table->boolean('away_from_assignment')->default(false)->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('school_user', fn (Blueprint $t) => $t->dropColumn('away_from_assignment'));
        Schema::dropIfExists('assignment_rules');
    }
};
