<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Results;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;

/** Student profile tab: computed term marks per class group and period (staff only). */
class GradesTab implements Slot
{
    public function key(): string
    {
        return 'grades';
    }

    public function order(): int
    {
        return 50;
    }

    public function label(): string
    {
        return 'sis_gradebook.tab_grades';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student && Sis::enabled()
            && $viewer->can('sis_grades.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        return [
            'rows' => Results::termResultsFor($subject)->map(fn ($r) => [
                'id' => $r->id,
                'period' => $r->period?->name,
                'subject' => $r->classGroup?->course?->subject?->displayName() ?? $r->classGroup?->name,
                'subjectAr' => $r->classGroup?->course?->subject?->name_ar,
                'classGroup' => $r->classGroup?->name,
                'percent' => $r->percent,
                'band' => $r->band,
                'points' => $r->points,
                'ruleVersion' => $r->rule_version,
            ])->values()->all(),
        ];
    }
}
