<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('touchpoints', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('inquiry_id')->constrained()->cascadeOnDelete();
            $t->string('source', 40);
            $t->string('campaign', 120)->nullable();
            $t->timestamp('touched_at');
            $t->timestamps();
            $t->index(['school_id', 'inquiry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('touchpoints');
    }
};
