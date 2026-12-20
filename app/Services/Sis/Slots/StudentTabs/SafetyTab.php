<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Http\Controllers\Sis\SafetyController;
use App\Models\Sis\MedicalAlert;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Slots\Slot;

/** Safety tab (SIS-16): the alerts, pickup people and (if allowed) the restricted incident log for one student. */
class SafetyTab implements Slot
{
    public function key(): string
    {
        return 'safety';
    }

    public function order(): int
    {
        return 30;
    }

    public function label(): string
    {
        return 'sis_students.tab_safety';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student
            && $viewer->can('sis_safety.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $detail = SafetyController::detail($viewer, $subject);

        return [
            'alerts' => $detail['alerts'],
            'pickup' => $detail['pickup'],
            'guardianPickups' => $detail['guardianPickups'],
            'incidents' => $detail['incidents'],
            'canEdit' => (bool) $viewer->can('sis_safety.edit'),
        ];
    }
}
