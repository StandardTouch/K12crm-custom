<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Student;
use App\Services\Sis\Results;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;

/** Parent child page: published results only. Unpublished marks never reach a parent. */
class GradesSection implements Slot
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
        return $viewer instanceof Guardian && $subject instanceof Student && Sis::enabled()
            && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        return ['published' => Results::publishedFor($subject)];
    }
}
