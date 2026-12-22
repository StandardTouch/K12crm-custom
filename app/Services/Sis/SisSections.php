<?php

namespace App\Services\Sis;

use App\Models\Section;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\StaffAssignment;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Sections of the SIS year: the roster on a date, the homeroom teacher, and teacher assignments. */
class SisSections
{
    public const TEACHER_ROLES = ['Teacher', 'Homeroom teacher'];

    /** Sections of a year, optionally limited to campuses. */
    public static function forYear(AcademicYear $year, ?array $campusIds = null)
    {
        return Section::with(['grade:id,name', 'campus:id,name'])
            ->where('academic_year_id', $year->id)
            ->when($campusIds !== null, fn ($q) => $q->whereIn('campus_id', $campusIds))
            ->orderBy('grade_id')->orderBy('name')->get();
    }

    /**
     * Sections a student enrolled in this year, campus and grade may be placed in. Includes admissions sections
     * that have no academic_year_id but the same start year in sections.academic_year.
     */
    public static function forPlacement(AcademicYear $year, int $campusId, int $gradeId)
    {
        return Section::where('campus_id', $campusId)->where('grade_id', $gradeId)
            ->where(fn ($q) => $q->where('academic_year_id', $year->id)
                ->orWhere(fn ($w) => $w->whereNull('academic_year_id')->where('academic_year', (int) $year->starts_on->year)))
            ->orderBy('name')->get();
    }

    /** The homeroom teacher of a section on a date. */
    public static function homeroomOn(Section $section, string $date): ?StaffAssignment
    {
        return StaffAssignment::with('user:id,name')->where('section_id', $section->id)->where('role', 'homeroom')->onDate($date)
            ->orderByDesc('starts_on')->first();
    }

    /**
     * Makes a user the homeroom teacher of a section from a date. The previous homeroom assignment ends the day
     * before, and points at the new one through replaced_by.
     */
    public static function assignHomeroom(Section $section, User $teacher, Carbon $startsOn, User $by): StaffAssignment
    {
        Sis::assertEnabled();

        return DB::transaction(function () use ($section, $teacher, $startsOn, $by) {
            $current = StaffAssignment::where('section_id', $section->id)->where('role', 'homeroom')->onDate($startsOn->toDateString())
                ->lockForUpdate()->first();

            $new = StaffAssignment::create([
                'school_id' => $section->school_id, 'user_id' => $teacher->id, 'section_id' => $section->id,
                'role' => 'homeroom', 'starts_on' => $startsOn->toDateString(),
            ]);

            if ($current) {
                $end = $startsOn->copy()->subDay();
                if ($end->lt($current->starts_on)) {
                    $end = $current->starts_on->copy();
                }
                $current->update(['ends_on' => $end->toDateString(), 'replaced_by' => $new->id]);
            }

            SisAudit::record('section.homeroom', $section, $current ? ['user_id' => $current->user_id] : null, ['user_id' => $teacher->id, 'starts_on' => $startsOn->toDateString()], 'ui', $by);

            return $new;
        });
    }

    /** Staff users with a teacher role in the current school, for the assign picker. */
    public static function teacherOptions()
    {
        return User::whereHas('roles', fn ($q) => $q->where('roles.school_id', Tenant::id())->whereIn('roles.name', self::TEACHER_ROLES))
            ->orderBy('name')->get(['id', 'name']);
    }
}
