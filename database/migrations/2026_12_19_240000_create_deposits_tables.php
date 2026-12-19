<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposit_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('grade_id')->nullable()->constrained()->cascadeOnDelete(); // null = every grade
            $t->bigInteger('amount_minor');
            $t->boolean('refundable')->default(true);
            $t->timestamps();
        });

        Schema::create('deposits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('application_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->bigInteger('amount_minor');
            $t->boolean('refundable')->default(true);
            $t->bigInteger('applied_minor')->default(0);
            $t->string('status', 20)->default('Invoiced'); // Invoiced, Paid, Applied
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposits');
        Schema::dropIfExists('deposit_rules');
    }
};
