<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Works every invoice status out from payments, credit notes and refunds. No history rows, no automation. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('invoices')->orderBy('id')->chunkById(500, function ($invoices) {
            foreach ($invoices as $i) {
                $net = (int) DB::table('payments')->where('invoice_id', $i->id)
                    ->whereIn('status', ['Succeeded', 'PartiallyRefunded', 'Refunded'])
                    ->sum(DB::raw('amount_minor - refunded_minor'));
                $credited = (int) DB::table('credit_notes')->where('invoice_id', $i->id)->sum('total_minor');
                $refunded = (int) DB::table('refunds')->where('invoice_id', $i->id)->sum('amount_minor');
                $balance = max(0, $i->total_minor - $net - $credited);
                $status = match (true) {
                    $refunded > 0 && $net === 0 => 'Refunded',
                    $balance === 0 => 'Paid',
                    $refunded > 0 => 'PartiallyRefunded',
                    default => 'Unpaid',
                };
                if ($status !== $i->status) {
                    DB::table('invoices')->where('id', $i->id)->update(['status' => $status]);
                }
            }
        });
    }

    public function down(): void {}
};
