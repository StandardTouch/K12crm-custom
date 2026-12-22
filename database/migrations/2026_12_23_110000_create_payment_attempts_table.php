<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('driver', 20); // fake|hyperpay
            $t->string('checkout_id', 100);
            $t->bigInteger('amount_minor'); // asked for at checkout, from Finance::balanceDue
            $t->char('currency', 3);
            $t->string('status', 20)->default('Pending'); // Pending|Succeeded|Failed|Mismatch
            $t->bigInteger('paid_minor')->nullable(); // amount the gateway confirmed
            $t->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $t->timestamps();
            $t->unique(['driver', 'checkout_id']);
            $t->index(['invoice_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');
    }
};
