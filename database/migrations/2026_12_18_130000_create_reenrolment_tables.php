<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reenrolment_cycles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('academic_year');
            $t->date('opens_on')->nullable();
            $t->date('closes_on')->nullable();
            $t->bigInteger('deposit_minor')->default(0); // 0 means no deposit
            $t->string('status', 10)->default('Open'); // Open, Closed
            $t->timestamps();
            $t->unique(['school_id', 'academic_year']);
        });

        Schema::create('reenrolment_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('cycle_id')->constrained('reenrolment_cycles')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('family_id')->constrained()->cascadeOnDelete();
            $t->string('status', 20)->default('Not sent'); // Not sent, Sent, Confirmed, Not returning, Undecided
            $t->string('reason', 300)->nullable();        // why a family is not returning
            $t->boolean('needs_transport')->default(false);
            $t->string('note', 500)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('responded_at')->nullable();
            $t->bigInteger('deposit_minor')->default(0); // what was due when the family confirmed
            $t->timestamps();
            $t->unique(['cycle_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reenrolment_records');
        Schema::dropIfExists('reenrolment_cycles');
    }
};
