<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('subject_type', 80);
            $t->unsignedBigInteger('subject_id');
            $t->string('from_status', 40)->nullable();
            $t->string('to_status', 40);
            $t->string('actor_type', 10); // staff, parent, system
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('reason', 300)->nullable();
            $t->timestamps();
            $t->index(['school_id', 'subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_changes');
    }
};
