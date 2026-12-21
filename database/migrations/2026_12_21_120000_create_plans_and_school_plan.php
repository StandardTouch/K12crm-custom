<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Placeholder plans. Caps are for display only until the super admin decides how to enforce them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->unsignedInteger('seat_cap')->nullable();
            $table->unsignedInteger('monthly_message_cap')->nullable();
            $table->unsignedInteger('ai_call_cap')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('plans')->insert([
            ['name' => 'Starter', 'seat_cap' => 25, 'monthly_message_cap' => 2000, 'ai_call_cap' => 500, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Growth', 'seat_cap' => 75, 'monthly_message_cap' => 10000, 'ai_call_cap' => 3000, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Enterprise', 'seat_cap' => null, 'monthly_message_cap' => null, 'ai_call_cap' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('schools', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->after('crm_enabled')->constrained('plans')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('schools', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
        });
        Schema::dropIfExists('plans');
    }
};
