<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lookup_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('list', 40);
            $table->string('key', 60);
            $table->string('label_en', 120);
            $table->string('label_ar', 120)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id', 'list', 'key']);
        });

        Schema::table('inquiries', function (Blueprint $table) {
            $table->string('lost_note', 255)->nullable()->after('lost_reason');
        });
    }

    public function down(): void
    {
        Schema::table('inquiries', fn (Blueprint $t) => $t->dropColumn('lost_note'));
        Schema::dropIfExists('lookup_values');
    }
};
