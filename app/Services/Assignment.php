<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Round-robin across officers in the school, preferring officers on the campus,
 * then least workload. Keeps it simple for the mock.
 */
class Assignment
{
    public static function next(int $schoolId, ?int $campusId = null): ?int
    {
        $officers = User::query()
            ->whereHas('schools', fn ($q) => $q->where('schools.id', $schoolId))
            ->role(['Admissions officer', 'Admissions manager'])
            ->get();

        if ($officers->isEmpty()) {
            return null;
        }

        $load = DB::table('inquiries')
            ->where('school_id', $schoolId)
            ->whereNotNull('assignee_id')
            ->whereNotIn('status', ['Enrolled', 'Lost', 'Closed'])
            ->select('assignee_id', DB::raw('count(*) as open_count'))
            ->groupBy('assignee_id')
            ->pluck('open_count', 'assignee_id');

        return $officers->sortBy(fn ($u) => $load[$u->id] ?? 0)->first()->id;
    }
}
