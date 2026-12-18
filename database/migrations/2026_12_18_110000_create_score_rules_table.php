<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('score_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('label', 120);
            $t->string('condition', 30); // always, source, has_phone, has_email, has_grade
            $t->string('value', 80)->nullable(); // the source name for "source"
            $t->smallInteger('points');  // may be negative
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('score_rules');
    }
};
