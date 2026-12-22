<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Sis\SubjectChoice;
use App\Models\Student;
use App\Services\Sis\Progression;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;

/** Parent child page: subject choices in windows open to parents now, with the child's current picks. */
class ChoicesSection implements Slot
{
    public function key(): string
    {
        return 'choices';
    }

    public function order(): int
    {
        return 40;
    }

    public function label(): string
    {
        return 'sis_progression.tab_choices';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof Guardian && $subject instanceof Student && Sis::enabled()
            && SisPolicy::canSeeStudent($viewer, $subject)
            && Progression::openWindows(null, Progression::gradeIdFor($subject))->contains(fn ($w) => in_array($w->audience, ['parents', 'both'], true));
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $windows = Progression::openWindows(null, Progression::gradeIdFor($subject))->filter(fn ($w) => in_array($w->audience, ['parents', 'both'], true));
        $picked = SubjectChoice::where('student_id', $subject->id)->get()->groupBy('window_id');

        return [
            'studentId' => $subject->id,
            'windows' => $windows->map(fn ($w) => [
                'id' => $w->id,
                'name' => $w->name,
                'closesOn' => $w->closes_on->toDateString(),
                'options' => $w->options->map(fn ($o) => [
                    'courseId' => $o->course_id,
                    'name' => $o->course?->subject?->displayName() ?? ('#'.$o->course_id),
                    'full' => $o->capacity !== null && SubjectChoice::where('window_id', $w->id)->where('course_id', $o->course_id)
                        ->where('status', 'chosen')->count() >= $o->capacity,
                ])->values(),
                'picked' => ($picked->get($w->id) ?? collect())->map(fn ($c) => ['courseId' => $c->course_id, 'status' => $c->status])->values(),
            ])->values(),
        ];
    }
}
