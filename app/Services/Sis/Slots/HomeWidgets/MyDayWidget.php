<?php

namespace App\Services\Sis\Slots\HomeWidgets;

use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Safety;
use App\Services\Sis\Slots\Slot;
use Illuminate\Support\Carbon;

/**
 * "My day" for staff: today's classes, the registers for them, students with alerts in those classes, and birthdays.
 * Only students in the viewer's own classes today are counted.
 */
class MyDayWidget implements Slot
{
    public function key(): string
    {
        return 'my_day';
    }

    public function order(): int
    {
        return 10;
    }

    public function label(): string
    {
        return 'sis_students.widget_my_day';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $viewer->can('sis.access');
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $today = Carbon::today();
        $assignments = StaffAssignment::with(['section.grade:id,name', 'classGroup:id,name'])
            ->where('user_id', $viewer->id)->onDate($today->toDateString())->get();
        $sectionIds = $assignments->whereNotNull('section_id')->pluck('section_id')->unique()->values();
        $groupIds = $assignments->whereNotNull('class_group_id')->pluck('class_group_id')->unique()->values();

        $registers = AttendanceRegister::whereIn('section_id', $sectionIds)->whereDate('date', $today->toDateString())->get()
            ->groupBy('section_id');

        $studentIds = SectionPlacement::onDate($today->toDateString())->whereIn('section_id', $sectionIds)->pluck('student_id')
            ->merge(ClassGroupMember::onDate($today->toDateString())->whereIn('class_group_id', $groupIds)->pluck('student_id'))
            ->unique()->values();

        $alerts = MedicalAlert::with('student:id,first_name,last_name')->whereIn('student_id', $studentIds)
            ->where('active', true)->whereIn('visible_to', Safety::levelsFor($viewer))->orderBy('id')->limit(10)->get()
            ->map(fn (MedicalAlert $a) => ['student' => $a->student?->fullName(), 'condition' => $a->condition, 'severity' => $a->severity])
            ->values();

        $birthdays = Student::whereIn('id', $studentIds)
            ->whereRaw("DATE_FORMAT(date_of_birth, '%m-%d') = ?", [$today->format('m-d')])
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn (Student $s) => ['name' => $s->fullName()])->values();

        return [
            'today' => $today->toDateString(),
            'classes' => $assignments->map(fn ($a) => [
                'name' => $a->section ? trim(($a->section->grade?->name ? $a->section->grade->name.' · ' : '').$a->section->name) : $a->classGroup?->name,
                'role' => $a->role,
                'register' => $a->section_id
                    ? (($registers[$a->section_id] ?? collect())->contains(fn ($r) => $r->submitted_at !== null) ? 'submitted' : 'due')
                    : null,
            ])->values(),
            'students' => $studentIds->count(),
            'alerts' => $alerts,
            'birthdays' => $birthdays,
        ];
    }
}
