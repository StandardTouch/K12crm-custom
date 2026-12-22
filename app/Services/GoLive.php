<?php

namespace App\Services;

use App\Models\ApplicationForm;
use App\Models\Campus;
use App\Models\FeeItem;
use App\Models\Grade;
use App\Models\IntegrationSetting;
use App\Models\MessageTemplate;
use App\Models\School;
use App\Models\SeatCapacity;
use App\Models\Section;
use App\Models\StaffInvitation;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\GradingPeriod;
use App\Services\Sis\Sis;

/**
 * Checks a school needs before it goes live, across CRM and SIS. Shown on the settings General tab and
 * the dashboard, and each one links to where it is fixed. The SIS checks only appear when SIS is on.
 * Call with the school set as the tenant.
 */
class GoLive
{
    /** @return array<int, array{key: string, area: string, label: string, done: bool, href: string, action: string}> */
    public static function checks(School $school): array
    {
        $check = fn (string $key, string $area, bool $done, string $href) => [
            'key' => $key, 'area' => $area, 'label' => __('settings.golive.'.$key), 'done' => $done, 'href' => $href, 'action' => __('settings.golive_action.'.$key),
        ];

        $checks = [
            $check('profile', 'crm', (bool) $school->setting('setup.profile'), '/settings/setup?step=profile'),
            $check('localisation', 'crm', (bool) $school->setting('setup.localisation'), '/settings'),
            $check('campuses', 'crm', Campus::exists(), '/settings/setup?step=campuses'),
            $check('grades', 'crm', Grade::exists(), '/settings/setup?step=grades'),
            $check('staff', 'crm', self::staffInvited($school), '/settings/setup?step=staff'),
            $check('form', 'crm', ApplicationForm::where('audience', 'parent')->where('status', 'published')->exists(), '/forms'),
            $check('seats', 'crm', SeatCapacity::where('max_seats', '>', 0)->exists(), '/seats'),
            $check('sections', 'crm', Section::exists(), '/seats/sections'),
            $check('fees', 'crm', FeeItem::where('amount_minor', '>', 0)->exists(), '/finance'),
            $check('messages', 'crm', MessageTemplate::exists() || IntegrationSetting::whereIn('service', ['email', 'whatsapp'])->whereNotIn('driver', ['null', 'fake', 'real'])->exists(), '/settings/templates'),
        ];

        if (Sis::enabled($school)) {
            $checks[] = $check('academic_year', 'sis', AcademicYear::where('status', 'active')->exists(), '/sis/setup/years');
            $checks[] = $check('grading_periods', 'sis', GradingPeriod::exists(), '/sis/setup/years');
            $checks[] = $check('structure', 'sis', ClassGroup::whereHas('members')->exists(), '/sis/setup/structure');
        }

        return $checks;
    }

    /** @return array{done: int, total: int} */
    public static function summary(array $checks): array
    {
        return ['done' => count(array_filter($checks, fn ($c) => $c['done'])), 'total' => count($checks)];
    }

    /** Active staff plus open invites reach two. The first administrator's own pending invite is only one. */
    private static function staffInvited(School $school): bool
    {
        $invited = StaffInvitation::where('school_id', $school->id)->pending()->where('expires_at', '>', now())->count();

        return StaffMembers::activeUserIds($school->id)->count() + $invited >= 2;
    }
}
