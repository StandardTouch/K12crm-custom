<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Admission Approved" now emails parents by default. Only stage rows nobody has edited since they were
 * seeded are switched on, so a school that changed the stage keeps its own choice. Data only.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('admission_stages')->where('key', 'Admission Approved')->where('notify_parent', false)
            ->where(fn ($q) => $q->whereNull('updated_at')->orWhereColumn('updated_at', 'created_at'))
            ->update(['notify_parent' => true]);
    }

    public function down(): void
    {
        // The switched rows cannot be told apart from ones a school switched on itself.
    }
};
