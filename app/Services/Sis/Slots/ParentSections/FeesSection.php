<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Student;
use App\Services\Sis\Fees;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\SisPolicy;

/** Parent portal child page: balance and invoices for one child, with the source and time (SIS-17). */
class FeesSection implements Slot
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
        return $viewer instanceof Guardian && $subject instanceof Student && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        /** @var Student $subject */
        $fees = Fees::summaryFor($subject);

        return ['fees' => $fees];
    }
}
