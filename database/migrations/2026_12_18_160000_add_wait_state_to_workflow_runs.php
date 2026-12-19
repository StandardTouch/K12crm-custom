<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('workflow_runs', function (Blueprint $t) {
            $t->unsignedSmallInteger('step_index')->default(0);
            $t->timestamp('resume_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('workflow_runs', function (Blueprint $t) {
            $t->dropIndex(['resume_at']);
            $t->dropColumn(['step_index', 'resume_at']);
        });
    }
};
