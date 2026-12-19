<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_task_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('task_id')->constrained()->cascadeOnDelete();
            $t->foreignId('calendar_connection_id')->constrained()->cascadeOnDelete();
            $t->string('external_id', 255);
            $t->string('fingerprint', 40)->nullable();
            $t->timestamps();
            $t->unique(['task_id', 'calendar_connection_id'], 'cal_task_links_task_conn');
            $t->unique(['calendar_connection_id', 'external_id'], 'cal_task_links_conn_ext');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_task_links');
    }
};
