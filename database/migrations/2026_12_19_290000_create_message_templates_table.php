<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('key', 60);
            $t->string('language', 2); // en, ar
            $t->string('subject', 200)->nullable();
            $t->text('body');
            $t->string('wa_status', 16)->default('Not submitted'); // Not submitted, Pending, Approved, Rejected
            $t->timestamps();
            $t->unique(['school_id', 'key', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_templates');
    }
};
