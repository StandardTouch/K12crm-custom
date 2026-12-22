<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The head of department of a subject, used to limit who may grade its class groups. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sis_subjects', function (Blueprint $t) {
            $t->foreignId('head_user_id')->nullable()->after('is_core')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sis_subjects', function (Blueprint $t) {
            $t->dropConstrainedForeignId('head_user_id');
        });
    }
};
