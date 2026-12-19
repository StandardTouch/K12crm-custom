<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('number', 20);
            $t->unique(['school_id', 'number']);
            $t->string('reason', 300);
            $t->bigInteger('subtotal_minor');
            $t->bigInteger('vat_minor');
            $t->bigInteger('total_minor');
            $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('issued_at');
            $t->timestamps();
        });

        Schema::create('credit_note_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
            $t->string('description', 200);
            $t->bigInteger('amount_minor');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_note_lines');
        Schema::dropIfExists('credit_notes');
    }
};
