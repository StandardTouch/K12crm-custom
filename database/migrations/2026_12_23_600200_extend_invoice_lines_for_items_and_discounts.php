<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_lines', function (Blueprint $t) {
            $t->foreignId('fee_item_id')->nullable()->constrained('fee_items')->nullOnDelete();
            $t->string('kind', 15)->default('fee');
            $t->boolean('taxable')->default(true);
            $t->bigInteger('vat_minor')->nullable(); // only on deposit credit lines
            $t->foreignId('discount_rule_id')->nullable()->constrained('discount_rules')->nullOnDelete();
            $t->string('status', 10)->default('applied');
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_reason', 300)->nullable();
        });
        DB::table('invoice_lines')->where('description', 'Deposit credit')->where('kind', 'fee')->update(['kind' => 'deposit_credit', 'taxable' => false]);
    }

    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $t) {
            $t->dropConstrainedForeignId('fee_item_id');
            $t->dropConstrainedForeignId('discount_rule_id');
            $t->dropConstrainedForeignId('decided_by');
            $t->dropColumn(['kind', 'taxable', 'vat_minor', 'status', 'decided_at', 'decision_reason']);
        });
    }
};
