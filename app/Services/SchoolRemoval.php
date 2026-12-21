<?php

namespace App\Services;

use App\Models\School;
use Illuminate\Support\Facades\DB;

/**
 * Removes a test or demo school and every row stored for it. Only the platform super admin can reach it
 * (Platform\SchoolsController::destroy). The platform audit log is kept, so the record of the removal stays.
 */
class SchoolRemoval
{
    /** Demo schools, and schools whose name starts with the word "Test". Anything else is never removed from here. */
    public static function allowed(School $school): bool
    {
        return (bool) $school->is_demo || preg_match('/^test(\s|$)/i', trim($school->name)) === 1;
    }

    /** @return int rows removed */
    public static function remove(School $school): int
    {
        $tables = collect(DB::select(
            "SELECT TABLE_NAME AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'school_id'"
        ))->pluck('t')->reject(fn ($t) => in_array($t, ['schools', 'platform_audit_logs'], true));

        $removed = 0;
        // Foreign keys are switched off only for this delete, so child rows can go in any order. Always switched back on.
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $table) {
                $removed += DB::table($table)->where('school_id', $school->id)->delete();
            }
            $removed += DB::table('schools')->where('id', $school->id)->delete();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        return $removed;
    }
}
