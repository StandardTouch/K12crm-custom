<?php

namespace App\Services\Sis\Demo;

use App\Models\Campus;
use App\Models\Grade;
use App\Models\Section;
use App\Models\School;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Course;
use App\Models\Sis\Period;
use App\Models\Sis\Room;
use App\Models\Sis\Subject;
use App\Models\Sis\TimetableVersion;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\SchoolCalendar;
use App\Services\Sis\Sis;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\Timetable;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

/**
 * Demo timetable (order 30, after students). Idempotent.
 *  - Four subjects, a course for each subject and each demo grade, and a class group for each demo section and course.
 *  - Class group members are the students on each section's roster at the start of the year.
 *  - Two demo rooms per campus.
 *  - One published five-day timetable per campus that has sections. Lessons are placed greedily, so the demo
 *    timetable has no clashes: a lesson only goes where the clash check finds nothing new.
 */
class TimetableDemo implements SisDemoPart
{
    private const SUBJECTS = [
        'ENG' => ['English', 'اللغة الإنجليزية'],
        'MATH' => ['Maths', 'الرياضيات'],
        'SCI' => ['Science', 'العلوم'],
        'ARA' => ['Arabic', 'اللغة العربية'],
    ];

    public function order(): int
    {
        return 30;
    }

    public function load(School $school): void
    {
        $year = Sis::currentYear();
        if (! $year) {
            return;
        }

        $subjects = $this->subjects();
        $sections = Section::where('academic_year_id', $year->id)->with('grade')->get();
        $teachers = User::whereHas('roles', fn ($q) => $q->where('roles.school_id', $school->id)->whereIn('roles.name', ['Teacher', 'Homeroom teacher']))
            ->orderBy('id')->get();

        foreach ($sections->groupBy('campus_id') as $campusId => $campusSections) {
            $campus = Campus::find($campusId);
            if (! $campus) {
                continue;
            }
            $rooms = $this->rooms($campus);
            $groups = $this->classGroups($year, $campus, $campusSections, $subjects);
            $this->version($year, $campus, $groups, $rooms, $teachers);
        }
    }

    /** @return array<string, Subject> */
    private function subjects(): array
    {
        $out = [];
        foreach (self::SUBJECTS as $code => [$en, $ar]) {
            $out[$code] = Subject::firstOrCreate(['code' => $code], ['name_en' => $en, 'name_ar' => $ar, 'is_core' => true, 'is_demo' => true]);
        }

        $head = User::whereHas('roles', fn ($q) => $q->where('roles.school_id', Tenant::id())->where('roles.name', 'Head of department'))
            ->orderBy('id')->first();
        if ($head) {
            Subject::whereIn('id', collect($out)->pluck('id'))->whereNull('head_user_id')->update(['head_user_id' => $head->id]);
        }

        return $out;
    }

    /** @return list<Room> */
    private function rooms(Campus $campus): array
    {
        $rooms = [];
        foreach (['Demo room 1', 'Demo room 2'] as $name) {
            $rooms[] = Room::firstOrCreate(['campus_id' => $campus->id, 'name' => $name], ['capacity' => 24, 'is_demo' => true]);
        }

        return $rooms;
    }

    /** One class group per section and subject, with the section roster as members. */
    private function classGroups($year, Campus $campus, $sections, array $subjects): array
    {
        $groups = [];
        foreach ($sections as $section) {
            foreach ($subjects as $code => $subject) {
                $course = Course::firstOrCreate(
                    ['subject_id' => $subject->id, 'grade_id' => $section->grade_id],
                    ['is_mandatory' => true, 'is_demo' => true]
                );
                $group = ClassGroup::firstOrCreate(
                    ['course_id' => $course->id, 'section_id' => $section->id, 'academic_year_id' => $year->id],
                    ['campus_id' => $campus->id, 'name' => $section->grade->name.' '.$section->name.' '.$code, 'code' => $code.$section->id, 'is_demo' => true]
                );
                $this->members($group, $section, $year);
                $groups[] = $group;
            }
        }

        return $groups;
    }

    private function members(ClassGroup $group, Section $section, $year): void
    {
        $studentIds = \App\Models\Sis\SectionPlacement::where('section_id', $section->id)->onDate($year->starts_on->toDateString())->pluck('student_id');
        foreach (Student::whereIn('id', $studentIds)->pluck('id') as $studentId) {
            ClassGroupMember::firstOrCreate(
                ['class_group_id' => $group->id, 'student_id' => $studentId],
                ['school_id' => $group->school_id, 'starts_on' => $year->starts_on->toDateString()]
            );
        }
    }

    /**
     * Creates, approves and publishes one demo version for the campus, unless it already exists.
     *
     * @param  list<ClassGroup>  $groups
     * @param  list<Room>  $rooms
     */
    private function version($year, Campus $campus, array $groups, array $rooms, $teachers): void
    {
        if (TimetableVersion::where('campus_id', $campus->id)->where('is_demo', true)->exists() || ! $groups || ! $teachers->count()) {
            return;
        }

        $periods = SchoolCalendar::scheduleFor(Carbon::parse($year->starts_on), $campus->id)?->periods()
            ->where('is_break', false)->orderBy('sort')->get() ?? collect();
        if ($periods->isEmpty()) {
            return;
        }

        $version = Timetable::createVersion([
            'academic_year_id' => $year->id, 'campus_id' => $campus->id, 'name' => 'Demo timetable', 'cycle_days' => 5,
        ]);
        $version->update(['is_demo' => true]);

        $placed = [];
        foreach ($groups as $group) {
            $row = $this->place($version, $group, $periods, $rooms, $teachers, $placed);
            if ($row) {
                $placed[] = $row;
            }
        }

        try {
            Timetable::approve($version);
            Timetable::publish($version, Carbon::parse($year->starts_on));
        } catch (SisRuleException) {
            // A demo that cannot be published is left as a draft; the demo still loads.
        }
    }

    /**
     * Tries each day, period, teacher and room until the lesson adds no clash. Saves it and returns its row
     * (the shape Timetable::checkClashes reads), or null when no place is free.
     *
     * @param  list<array<string, mixed>>  $placed
     * @return array<string, mixed>|null
     */
    private function place(TimetableVersion $version, ClassGroup $group, $periods, array $rooms, $teachers, array $placed): ?array
    {
        foreach (range(1, 5) as $day) {
            foreach ($periods as $period) {
                foreach ($rooms as $room) {
                    foreach ($teachers as $teacher) {
                        $candidate = ['id' => null, 'day' => $day, 'period_id' => $period->id, 'class_group_id' => $group->id,
                            'room_id' => $room->id, 'room_ids' => [$room->id], 'user_id' => $teacher->id];
                        $rows = array_merge($placed, [$candidate]);
                        if (Timetable::checkClashes($rows, Carbon::parse($version->academicYear->starts_on)) === []) {
                            $slot = Timetable::saveSlot($version, [
                                'day' => $day, 'period_id' => $period->id, 'class_group_id' => $group->id,
                                'room_id' => $room->id, 'user_id' => $teacher->id,
                            ]);
                            // The teacher of the lesson also teaches the class group, so SisPolicy and the gradebook see it.
                            \App\Models\Sis\StaffAssignment::firstOrCreate(
                                ['class_group_id' => $group->id, 'user_id' => $teacher->id, 'role' => 'teacher'],
                                ['starts_on' => $version->academicYear->starts_on]
                            );

                            return array_merge($candidate, ['id' => $slot->id]);
                        }
                    }
                }
            }
        }

        return null;
    }
}
