<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workflow_runs', function (Blueprint $t) {
            // The steps chosen when the run started, after branches were decided. Null on older runs.
            $t->json('plan')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workflow_runs', function (Blueprint $t) {
            $t->dropColumn('plan');
        });
    }
};
