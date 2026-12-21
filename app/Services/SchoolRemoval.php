<?php

namespace App\Services;

use App\Models\School;
use App\Models\User;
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

    /** Users with no school left: not super admins, and not linked to any school. */
    public static function orphanUsers(): \Illuminate\Support\Collection
    {
        return DB::table('users')
            ->where('is_super_admin', false)
            ->whereNotIn('id', DB::table('school_user')->select('user_id'))
            ->orderBy('email')
            ->get(['id', 'name', 'email']);
    }

    /** Deletes the given users (super admins are never deleted here). @return list<string> emails removed */
    public static function deleteUsers(array $ids): array
    {
        $users = DB::table('users')->whereIn('id', $ids)->where('is_super_admin', false)->get(['id', 'email']);
        if ($users->isEmpty()) {
            return [];
        }
        $userIds = $users->pluck('id')->all();

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', $userIds)->delete();
            DB::table('model_has_permissions')->where('model_type', User::class)->whereIn('model_id', $userIds)->delete();
            if (DB::getSchemaBuilder()->hasTable('sessions')) {
                DB::table('sessions')->whereIn('user_id', $userIds)->delete();
            }
            DB::table('users')->whereIn('id', $userIds)->delete();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        return $users->pluck('email')->all();
    }

    /** @return array{rows: int, users: list<string>} rows removed, and the emails of users left with no school */
    public static function remove(School $school): array
    {
        $linkedUsers = DB::table('school_user')->where('school_id', $school->id)->pluck('user_id')->all();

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

        $orphanIds = DB::table('users')->whereIn('id', $linkedUsers)->where('is_super_admin', false)
            ->whereNotIn('id', DB::table('school_user')->select('user_id'))->pluck('id')->all();
        $emails = self::deleteUsers($orphanIds);

        return ['rows' => $removed, 'users' => $emails];
    }
}
