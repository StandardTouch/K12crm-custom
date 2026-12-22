<?php

namespace App\Services\Sis\Slots\HomeWidgets;

use App\Models\Sis\ClinicVisit;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\SafeguardingCase;
use App\Models\Sis\SupportPlan;
use App\Models\User;
use App\Services\Sis\Safety;
use App\Services\Sis\Slots\Slot;
use App\Support\Tenant;

/** Care inbox for nurse, counsellor and safeguarding lead. Counts only, each behind its own permission. */
class CareInboxWidget implements Slot
{
    public function key(): string
    {
        return 'care_inbox';
    }

    public function order(): int
    {
        return 5;
    }

    public function label(): string
    {
        return 'sis_wellbeing.care_inbox';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User
            && ($viewer->can('sis_clinic.view') || $viewer->can('sis_safeguarding.view') || $viewer->can('sis_support.view'));
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $tz = Tenant::school()?->timezone ?: config('app.timezone');
        $today = now($tz)->toDateString();
        $counts = [];
        $links = [];

        if ($viewer->can('sis_clinic.view')) {
            $counts['active_alerts'] = MedicalAlert::where('active', true)->whereIn('visible_to', Safety::levelsFor($viewer))->count();
            $counts['visits_today'] = ClinicVisit::whereBetween('visited_at', [now($tz)->startOfDay()->utc(), now($tz)->endOfDay()->utc()])->count();
        }
        if ($viewer->can('sis_safeguarding.view')) {
            $counts['my_cases'] = SafeguardingCase::where('lead_user_id', $viewer->id)->where('status', 'open')->count();
        }
        if ($viewer->can('sis_support.view')) {
            $counts['reviews_due'] = SupportPlan::where('status', 'active')->whereNotNull('review_on')->whereDate('review_on', '<=', $today)->count();
        }

        if (collect(['sis_behaviour.view', 'sis_support.view', 'sis_safeguarding.view', 'sis_clinic.view'])->contains(fn ($p) => $viewer->can($p))) {
            $links[] = '/sis/wellbeing';
        }
        if ($viewer->can('sis_safety.view')) {
            $links[] = '/sis/safety';
        }

        return ['counts' => $counts, 'links' => $links];
    }
}
