<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Sis\AcademicYear;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Fees;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\SisPolicy;

/** Student page tab: invoices, balance, payments and their verification (SIS-17). Read-only except verify. */
class FeesTab implements Slot
{
    public function key(): string
    {
        return 'fees';
    }

    public function order(): int
    {
        return 70;
    }

    public function label(): string
    {
        return 'sis_fees.tab';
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
        return [
            'fees' => Fees::summaryFor($subject),
            'studentId' => $subject->id,
            'can' => ['verify' => $viewer->can('sis_registrar.edit')],
        ];
    }
}
