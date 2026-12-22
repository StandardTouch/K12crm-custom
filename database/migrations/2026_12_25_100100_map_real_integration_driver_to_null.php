<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The old setup wizard wrote 'real', which no resolver understands. It behaves like 'null' today. Data only. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('integration_settings')->where('driver', 'real')->update(['driver' => 'null', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // The original values cannot be told apart from other 'null' rows, and nothing read them.
    }
};
