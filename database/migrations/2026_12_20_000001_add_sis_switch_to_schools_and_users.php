<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 5 (SIS): the per-school SIS switch and the StandardTouch super admin flag. Additive and nullable. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->boolean('sis_enabled')->default(false)->after('is_demo');
            $table->timestamp('sis_enabled_at')->nullable()->after('sis_enabled');
            $table->foreignId('sis_enabled_by')->nullable()->after('sis_enabled_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false)->after('is_demo');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_super_admin');
        });

        Schema::table('schools', function (Blueprint $table) {
            $table->dropForeign(['sis_enabled_by']);
            $table->dropColumn(['sis_enabled', 'sis_enabled_at', 'sis_enabled_by']);
        });
    }
};
