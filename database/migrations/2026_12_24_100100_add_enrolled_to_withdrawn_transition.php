<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Existing schools can withdraw an enrolled student. The table has no timestamps. Safe to run again. */
    public function up(): void
    {
        foreach (DB::table('admission_stages')->where('key', 'Enrolled')->distinct()->pluck('school_id') as $schoolId) {
            DB::table('stage_transitions')->insertOrIgnore(['school_id' => $schoolId, 'from_key' => 'Enrolled', 'to_key' => 'Withdrawn']);
        }
    }

    public function down(): void
    {
        DB::table('stage_transitions')->where('from_key', 'Enrolled')->where('to_key', 'Withdrawn')->delete();
    }
};
