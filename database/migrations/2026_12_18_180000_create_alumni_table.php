<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('alumni', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('family_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 160);
            $t->string('last_grade', 60)->nullable();
            $t->unsignedSmallInteger('leaving_year')->nullable();
            $t->string('contact_email')->nullable();
            $t->boolean('contact_consent')->default(false); // only consented alumni get invitations
            $t->string('current_school_or_work', 200)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['school_id', 'leaving_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alumni');
    }
};
