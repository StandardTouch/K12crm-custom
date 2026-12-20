<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS), lane A: a short code on class groups, used by timetable CSV imports. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sis_class_groups', function (Blueprint $table) {
            $table->string('code', 30)->nullable()->after('name');
            $table->index(['school_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::table('sis_class_groups', function (Blueprint $table) {
            $table->dropIndex(['school_id', 'code']);
            $table->dropColumn('code');
        });
    }
};
