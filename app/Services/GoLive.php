<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\FeeItem;
use App\Models\School;
use App\Models\Section;
use App\Models\User;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\GradingPeriod;
use App\Services\Sis\Sis;

/**
 * Checks a school needs before it goes live. Shown on the setup page. Each check says what to do and links to the page.
 * The SIS checks only appear when the school has the SIS switched on.
 */
class GoLive
{
    /** @return array<int, array{label: string, done: bool, where: string, action: string, href: string}> */
    public static function checks(School $school): array
    {
        $checks = [
            ['label' => 'At least one campus is set up', 'done' => Campus::exists(), 'where' => 'Settings > Lists', 'action' => 'Add your first campus under Lists.', 'href' => '/settings/lists'],
            ['label' => 'At least one class section exists', 'done' => Section::exists(), 'where' => 'Seats > Sections', 'action' => 'Create a section for a grade on a campus.', 'href' => '/seats/sections'],
            ['label' => 'At least one fee item has an amount', 'done' => FeeItem::where('amount_minor', '>', 0)->exists(), 'where' => 'Finance > Fee items', 'action' => 'Add a fee item with an amount.', 'href' => '/finance'],
            ['label' => 'Staff beyond the first administrator are invited', 'done' => User::whereHas('schools', fn ($q) => $q->where('schools.id', $school->id))->count() > 1, 'where' => 'Settings > Staff', 'action' => 'Invite your staff from the staff list on this page.', 'href' => '/settings'],
        ];

        if (Sis::enabled($school)) {
            $checks[] = ['label' => 'An active academic year is set', 'done' => AcademicYear::where('status', 'active')->exists(), 'where' => 'SIS > Setup > Academic years', 'action' => 'Create the academic year and make it active.', 'href' => '/sis/setup/years'];
            $checks[] = ['label' => 'Grading periods are set up', 'done' => GradingPeriod::exists(), 'where' => 'SIS > Setup > Academic years', 'action' => 'Add the grading periods for the year.', 'href' => '/sis/setup/years'];
            $checks[] = ['label' => 'Class groups have students', 'done' => ClassGroup::whereHas('members')->exists(), 'where' => 'SIS > Setup > Structure', 'action' => 'Create class groups and add students to them.', 'href' => '/sis/setup/structure'];
        }

        return $checks;
    }
}
