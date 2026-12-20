<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Progression;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;

/** Student profile tab: progress history by period and subject, with targets and open interventions. */
class ProgressTab implements Slot
{
    public function key(): string
    {
        return 'progress';
    }

    public function order(): int
    {
        return 70;
    }

    public function label(): string
    {
        return 'sis_progression.tab_progress';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student && Sis::enabled()
            && $viewer->can('sis_grades.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        return [
            'history' => Progression::history($subject),
            'eligibility' => Progression::eligibility($subject),
        ];
    }
}
