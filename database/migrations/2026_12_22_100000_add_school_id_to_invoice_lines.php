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
            $t->unsignedBigInteger('school_id')->nullable()->after('id');
        });
        DB::statement('UPDATE invoice_lines il JOIN invoices i ON i.id = il.invoice_id SET il.school_id = i.school_id');
        Schema::table('invoice_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('school_id')->nullable(false)->change();
            $t->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $t->index(['school_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::table('invoice_lines', function (Blueprint $t) {
            $t->dropForeign(['school_id']);
            $t->dropIndex(['school_id', 'invoice_id']);
            $t->dropColumn('school_id');
        });
    }
};
