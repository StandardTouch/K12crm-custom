<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Grade;
use App\Models\Campus;
use App\Models\Section;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\LifecycleEvent;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\SisPolicy;

/** Student page tab: lifecycle steps (promote, withdraw, graduate...) and their history (SIS-14). */
class LifecycleTab implements Slot
{
    public function key(): string
    {
        return 'lifecycle';
    }

    public function order(): int
    {
        return 60;
    }

    public function label(): string
    {
        return 'sis_lifecycle.tab';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        if (! $viewer instanceof User || ! $subject instanceof Student) {
            return false;
        }

        return $viewer->can('sis_students.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        /** @var Student $subject */
        $events = LifecycleEvent::where('student_id', $subject->id)->orderByDesc('effective_on')->orderByDesc('id')->get();

        return [
            'student' => ['id' => $subject->id, 'name' => $subject->fullName(), 'studentNo' => $subject->student_no],
            'status' => $subject->sis_status,
            'events' => $events->map(fn (LifecycleEvent $e) => [
                'id' => $e->id,
                'type' => $e->type,
                'effectiveOn' => $e->effective_on->toDateString(),
                'reason' => $e->reason,
                'leavingLetter' => $e->leaving_letter,
                'actor' => $e->actor?->name,
            ])->values(),
            'enrollments' => $subject->enrollments()->with(['grade:id,name', 'campus:id,name', 'academicYear:id,name'])->get()
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'status' => $e->status,
                    'year' => $e->academicYear?->name,
                    'grade' => $e->grade?->name,
                    'campus' => $e->campus?->name,
                    'startsOn' => $e->starts_on?->toDateString(),
                    'endsOn' => $e->ends_on?->toDateString(),
                    'authorityStatus' => $e->authority_status,
                ])->values(),
            'years' => AcademicYear::whereIn('status', ['draft', 'active'])->orderBy('starts_on')->get(['id', 'name', 'status'])->values(),
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->values(),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name'])->values(),
            'sections' => Section::orderBy('name')->get(['id', 'name', 'grade_id', 'campus_id', 'academic_year_id'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'gradeId' => $s->grade_id, 'campusId' => $s->campus_id, 'yearId' => $s->academic_year_id])
                ->values(),
            'can' => [
                'edit' => $viewer->can('sis_students.edit'),
                'lifecycle' => $viewer->can('sis_students.lifecycle'),
            ],
        ];
    }
}
