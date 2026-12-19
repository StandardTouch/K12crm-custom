<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            // The key is what applications store. It never changes after creation; labels can.
            $t->string('key', 60);
            $t->string('label_en', 80);
            $t->string('label_ar', 80)->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->string('colour', 9)->nullable();
            $t->boolean('is_system')->default(false);
            $t->boolean('ended')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['school_id', 'key']);
        });

        Schema::create('stage_transitions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('from_key', 60);
            $t->string('to_key', 60);
            $t->unique(['school_id', 'from_key', 'to_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_transitions');
        Schema::dropIfExists('admission_stages');
    }
};
