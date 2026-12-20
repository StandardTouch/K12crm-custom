<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Safeguarding;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\WellbeingViews;

/**
 * Wellbeing tab (SIS-26 to 29). Shows only the sub-tabs this viewer may see. Viewing safeguarding cases is audited.
 */
class WellbeingTab implements Slot
{
    public function key(): string
    {
        return 'wellbeing';
    }

    public function order(): int
    {
        return 40;
    }

    public function label(): string
    {
        return 'sis_students.tab_wellbeing';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student && SisPolicy::canSeeStudent($viewer, $subject)
            && ($viewer->can('sis_behaviour.view') || $viewer->can('sis_support.view') || $viewer->can('sis_students.view')
                || Safeguarding::canView($viewer) || $viewer->can('sis_clinic.view'));
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        return [
            'behaviour' => $viewer->can('sis_behaviour.view') ? WellbeingViews::behaviour($viewer, $subject) : null,
            'support' => WellbeingViews::support($viewer, $subject),
            'safeguarding' => WellbeingViews::safeguarding($viewer, $subject),
            'clinic' => WellbeingViews::clinic($viewer, $subject),
        ];
    }
}
