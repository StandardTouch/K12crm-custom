<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): exports must say why they were made. A nullable reason column on the audit log (SIS-20). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sis_audit_logs', function (Blueprint $table) {
            $table->string('reason', 300)->nullable()->after('ip');
        });
    }

    public function down(): void
    {
        Schema::table('sis_audit_logs', function (Blueprint $table) {
            $table->dropColumn('reason');
        });
    }
};
