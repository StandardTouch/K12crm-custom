<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Phase 5 (SIS) lane C: curriculum layouts need a few extra text fields on the homeroom comment
// (IB ATL and core, CBSE co-scholastic lines, early years areas). Stored as one json object.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sis_report_comments', function (Blueprint $table) {
            $table->json('extra')->nullable()->after('effort');
        });
    }

    public function down(): void
    {
        Schema::table('sis_report_comments', function (Blueprint $table) {
            $table->dropColumn('extra');
        });
    }
};
