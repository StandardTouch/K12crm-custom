<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reenrolment_cycles', function (Blueprint $t) {
            $t->json('grade_ids')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('reenrolment_records', function (Blueprint $t) {
            $t->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $t->timestamp('last_reminded_at')->nullable();
            $t->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('alumni', function (Blueprint $t) {
            $t->string('contact_phone', 30)->nullable();
            $t->timestamp('consent_at')->nullable();
            $t->foreignId('consent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('consent_source', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reenrolment_cycles', function (Blueprint $t) {
            $t->dropConstrainedForeignId('closed_by');
            $t->dropColumn(['grade_ids', 'closed_at']);
        });
        Schema::table('reenrolment_records', function (Blueprint $t) {
            $t->dropConstrainedForeignId('invoice_id');
            $t->dropConstrainedForeignId('answered_by');
            $t->dropColumn('last_reminded_at');
        });
        Schema::table('alumni', function (Blueprint $t) {
            $t->dropConstrainedForeignId('consent_by');
            $t->dropColumn(['contact_phone', 'consent_at', 'consent_source']);
        });
    }
};
