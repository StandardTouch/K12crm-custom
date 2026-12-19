<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Section;
use Illuminate\Validation\ValidationException;

/**
 * Sections within a grade. When a grade on a campus has sections in a year, its seats are the sum of
 * the sections, and an enrolment is placed into the section with the most free seats. A grade with no
 * sections keeps its single capacity and places nobody.
 */
class Sections
{
    public static function forGrade(int $campusId, int $gradeId, int $year)
    {
        return Section::where('campus_id', $campusId)->where('grade_id', $gradeId)->where('academic_year', $year)
            ->orderBy('name')->get();
    }

    /** Places an application being enrolled. Throws when the grade has sections and all are full. */
    public static function place(Application $app): ?Section
    {
        $sections = self::forGrade($app->campus_id, $app->grade_id, (int) $app->academic_year);
        if ($sections->isEmpty()) {
            return null;
        }

        $target = $sections->filter(fn (Section $s) => $s->free() > 0)->sortByDesc(fn (Section $s) => $s->free())->first();
        if (! $target) {
            throw ValidationException::withMessages(['stage' => 'Every section for this grade is full. Add a seat or a section first.']);
        }

        $target->increment('enrolled');
        $app->update(['section_id' => $target->id]);
        Activities::log($app, 'system', 'Placed in section '.$target->name.'.');

        return $target->refresh();
    }

    /** Seats and enrolled counts for a grade on a campus, summed over its sections. Null when it has none. */
    public static function totals(int $campusId, int $gradeId, int $year): ?array
    {
        $sections = self::forGrade($campusId, $gradeId, $year);
        if ($sections->isEmpty()) {
            return null;
        }

        return ['max' => (int) $sections->sum('max_seats'), 'enrolled' => (int) $sections->sum('enrolled')];
    }
}
