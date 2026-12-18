<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('discount_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('label', 120);
            $t->string('kind', 20); // sibling, staff, scholarship
            $t->unsignedTinyInteger('child_position')->nullable(); // sibling: 2 means the second child in the family
            $t->string('code', 40)->nullable();                   // scholarship code
            $t->unsignedInteger('percent_bp')->default(0);        // basis points, 1000 = 10%
            $t->boolean('needs_approval')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('installments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('sequence');
            $t->date('due_on');
            $t->bigInteger('amount_minor');
            $t->string('status', 10)->default('Due'); // Due, Paid, Overdue
            $t->timestamps();
            $t->unique(['invoice_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installments');
        Schema::dropIfExists('discount_rules');
    }
};
