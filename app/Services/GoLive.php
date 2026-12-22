<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\FeeItem;
use App\Models\School;
use App\Models\Section;
use App\Models\StaffInvitation;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\GradingPeriod;
use App\Services\Sis\Sis;

/**
 * Checks a school needs before it goes live. Shown on the setup page. Each check says where to fix it.
 * The SIS checks only appear when the school has the SIS switched on.
 */
class GoLive
{
    /** @return array<int, array{label: string, done: bool, where: string}> */
    public static function checks(School $school): array
    {
        $checks = [
            ['label' => 'At least one campus is set up', 'done' => Campus::exists(), 'where' => 'Settings > Setup > Campuses'],
            ['label' => 'At least one class section exists', 'done' => Section::exists(), 'where' => 'Seats > Sections'],
            ['label' => 'At least one fee item has an amount', 'done' => FeeItem::where('amount_minor', '>', 0)->exists(), 'where' => 'Finance > Fee items'],
            ['label' => 'Staff beyond the first administrator are invited', 'done' => self::staffInvited($school), 'where' => 'Settings > Staff'],
        ];

        if (Sis::enabled($school)) {
            $checks[] = ['label' => 'An active academic year is set', 'done' => AcademicYear::where('status', 'active')->exists(), 'where' => 'SIS > Setup > Academic years'];
            $checks[] = ['label' => 'Grading periods are set up', 'done' => GradingPeriod::exists(), 'where' => 'SIS > Setup > Academic years'];
            $checks[] = ['label' => 'Class groups have students', 'done' => ClassGroup::whereHas('members')->exists(), 'where' => 'SIS > Setup > Structure'];
        }

        return $checks;
    }

    /** Active staff plus open invites reach two. The first administrator's own pending invite is only one. */
    private static function staffInvited(School $school): bool
    {
        $invited = StaffInvitation::where('school_id', $school->id)->pending()->where('expires_at', '>', now())->count();

        return StaffMembers::activeUserIds($school->id)->count() + $invited >= 2;
    }
}
