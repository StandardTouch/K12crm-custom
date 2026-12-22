<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\School;
use App\Models\Inquiry;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Removes demo records and nothing else.
 *
 * A demo record is a row with is_demo = true. Its children (documents, invoices, payments, status history,
 * reviews, offers, seat holds, and the activity, task, message, call, appointment and workflow rows linked to
 * it) go with it. School setup stays: schools, campuses, grades, forms, fee items, document types, roles,
 * knowledge base, workflows, integrations and real staff accounts are kept.
 *
 * Pass a school to limit the removal to that school. Without one, every demo record is removed.
 */
class DemoData
{
    /** @return array<string, int> rows removed per table, for the confirmation message */
    public static function remove(?int $schoolId = null): array
    {
        $counts = [];

        DB::transaction(function () use ($schoolId, &$counts) {
            $scope = fn ($query) => $schoolId ? $query->where('school_id', $schoolId) : $query;

            $inquiryIds = $scope(Inquiry::withoutGlobalScopes()->where('is_demo', true))->pluck('id')->all();
            $applicationIds = $scope(Application::withoutGlobalScopes()->where('is_demo', true))->pluck('id')->all();
            $familyIds = $scope(Family::withoutGlobalScopes()->where('is_demo', true))->pluck('id')->all();

            // Links from other rows to the demo records, by subject (no database foreign key on these).
            foreach ([[Inquiry::class, $inquiryIds], [Application::class, $applicationIds]] as [$class, $ids]) {
                if (!$ids) {
                    continue;
                }
                foreach (['activities', 'tasks', 'appointments', 'messages', 'calls', 'workflow_runs'] as $table) {
                    $counts[$table] = ($counts[$table] ?? 0) + self::deleteSubjects($table, $class, $ids, $schoolId);
                }
            }

            if ($applicationIds) {
                $counts['sis_sync_logs'] = DB::table('sis_sync_logs')->whereIn('application_id', $applicationIds)->delete();
                $counts['applications'] = Application::withoutGlobalScopes()->whereIn('id', $applicationIds)->delete();
            }
            if ($inquiryIds) {
                $counts['inquiries'] = Inquiry::withoutGlobalScopes()->whereIn('id', $inquiryIds)->delete();
            }

            if ($familyIds) {
                $counts['students'] = Student::withoutGlobalScopes()->whereIn('family_id', $familyIds)->where('is_demo', true)->delete();
                $counts['guardians'] = Guardian::withoutGlobalScopes()->whereIn('family_id', $familyIds)->where('is_demo', true)->delete();
                $counts['families'] = Family::withoutGlobalScopes()->whereIn('id', $familyIds)->delete();
            }

            // Demo sign-in accounts. Only accounts whose every school is in scope are removed.
            $demoUsers = User::where('is_demo', true)->get()->filter(function (User $user) use ($schoolId) {
                $schoolIds = $user->allSchools()->pluck('schools.id')->all();

                return $schoolId ? $schoolIds === [] || $schoolIds === [$schoolId] : true;
            })->pluck('id')->all();

            if ($demoUsers) {
                DB::table('model_has_roles')->where('model_type', User::class)->whereIn('model_id', $demoUsers)->delete();
                DB::table('model_has_permissions')->where('model_type', User::class)->whereIn('model_id', $demoUsers)->delete();
                DB::table('school_user')->whereIn('user_id', $demoUsers)->delete();
                $counts['users'] = User::whereIn('id', $demoUsers)->delete();
            }
        });

        // SIS demo rows (years, terms, audit rows of demo schools) go too. Each demo school is cleared once.
        $sisSchools = $schoolId ? School::where('id', $schoolId)->get() : School::where('is_demo', true)->get();
        $sisRows = 0;
        foreach ($sisSchools as $school) {
            $sisRows += array_sum(\App\Services\Sis\SisDemo::clear($school));
        }
        if ($sisRows) {
            $counts['sis_rows'] = $sisRows;
        }

        return array_filter($counts);
    }

    private static function deleteSubjects(string $table, string $class, array $ids, ?int $schoolId): int
    {
        $query = DB::table($table)->where('subject_type', $class)->whereIn('subject_id', $ids);
        if ($schoolId && $table !== 'workflow_runs') {
            $query->where('school_id', $schoolId);
        }

        return $query->delete();
    }
}
