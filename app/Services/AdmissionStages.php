<?php

namespace App\Services;

use App\Models\AdmissionStage;
use App\Models\Application;
use App\Models\StageTransition;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * The admission stages a school uses, and which moves between them are allowed. Seeded per school
 * from the built-in list the first time it is read. Applications store the stage key, so renaming a
 * label never touches existing applications.
 */
class AdmissionStages
{
    /** Built-in stages in pipeline order, with the ended ones after them. */
    public const DEFAULTS = [
        'New Inquiry', 'Contacted', 'Follow-up', 'School Visit Booked', 'Application Started',
        'Application Submitted', 'Correction requested', 'Documents Pending', 'Assessment Scheduled', 'Under Review',
        'Admission Approved', 'Offer Sent', 'Offer Accepted', 'Payment Pending',
        'Registration Pending', 'Enrolled',
    ];

    /** Stages the family hears about by default: an update for them, or something they must do. */
    public const PARENT_FACING = [
        'Application Submitted', 'Documents Pending', 'Assessment Scheduled', 'Admission Approved', 'Waitlisted',
        'Payment Pending', 'Registration Pending', 'Enrolled',
    ];

    public static function ensure(?int $schoolId = null): void
    {
        $schoolId ??= Tenant::id();
        if ($schoolId === null) {
            return; // no school in context (e.g. a super admin's page): nothing to seed
        }
        if (AdmissionStage::withoutGlobalScopes()->where('school_id', $schoolId)->exists()) {
            return;
        }

        $transitions = array_merge(Application::TRANSITIONS, [
            'Correction requested' => array_merge(['Withdrawn'], CorrectionRequests::FROM_STAGES),
        ]);
        foreach (CorrectionRequests::FROM_STAGES as $from) {
            $transitions[$from] = array_merge($transitions[$from] ?? [], ['Correction requested']);
        }

        // firstOrCreate, not create: two requests can both see no stages and race to insert.
        // Each insert hits a unique key, so the loser re-reads the row instead of failing with a 500.
        DB::transaction(function () use ($schoolId, $transitions) {
            $sort = 10;
            foreach (self::DEFAULTS as $key) {
                AdmissionStage::withoutGlobalScopes()->firstOrCreate(['school_id' => $schoolId, 'key' => $key], ['label_en' => $key, 'sort' => $sort += 10, 'is_system' => true, 'ended' => false, 'active' => true, 'notify_parent' => in_array($key, self::PARENT_FACING, true)]);
            }
            foreach (Application::END_STATUSES as $key) {
                AdmissionStage::withoutGlobalScopes()->firstOrCreate(['school_id' => $schoolId, 'key' => $key], ['label_en' => $key, 'sort' => $sort += 10, 'is_system' => true, 'ended' => true, 'active' => true, 'notify_parent' => in_array($key, self::PARENT_FACING, true)]);
            }
            foreach ($transitions as $from => $tos) {
                foreach ($tos as $to) {
                    StageTransition::withoutGlobalScopes()->firstOrCreate(['school_id' => $schoolId, 'from_key' => $from, 'to_key' => $to]);
                }
            }
        });
    }

    /** @return \Illuminate\Support\Collection<int, AdmissionStage> all stages, active or not, in order */
    public static function all()
    {
        if (Tenant::id() === null) {
            // No school in context: return the built-in stages without saving anything.
            $sort = 10;
            $stages = [];
            foreach (self::DEFAULTS as $key) {
                $stages[] = new AdmissionStage(['key' => $key, 'label_en' => $key, 'sort' => $sort += 10, 'is_system' => true, 'ended' => false, 'active' => true, 'notify_parent' => in_array($key, self::PARENT_FACING, true)]);
            }
            foreach (Application::END_STATUSES as $key) {
                $stages[] = new AdmissionStage(['key' => $key, 'label_en' => $key, 'sort' => $sort += 10, 'is_system' => true, 'ended' => true, 'active' => true, 'notify_parent' => in_array($key, self::PARENT_FACING, true)]);
            }

            return collect($stages);
        }

        self::ensure();

        return AdmissionStage::orderBy('sort')->orderBy('id')->get();
    }

    /** Active stages that show as pipeline columns. @return list<string> keys */
    public static function columnKeys(): array
    {
        return self::all()->where('active', true)->where('ended', false)->pluck('key')->values()->all();
    }

    /** Active ended stages (Waitlisted, Rejected, Withdrawn, Closed, and any school ones). @return list<string> */
    public static function endKeys(): array
    {
        return self::all()->where('active', true)->where('ended', true)->pluck('key')->values()->all();
    }

    /** key => label in the current language, with the English label as the fallback. */
    public static function labels(): array
    {
        $ar = app()->getLocale() === 'ar';

        return self::all()->mapWithKeys(fn (AdmissionStage $s) => [$s->key => ($ar && $s->label_ar) ? $s->label_ar : $s->label_en])->all();
    }

    /** from key => [to keys], only for active stages. @return array<string, list<string>> */
    public static function transitions(): array
    {
        self::ensure();
        $active = self::all()->where('active', true)->pluck('key')->flip();
        $out = [];
        foreach (StageTransition::all() as $t) {
            if (isset($active[$t->from_key]) && isset($active[$t->to_key])) {
                $out[$t->from_key][] = $t->to_key;
            }
        }

        return $out;
    }

    public static function allowed(?string $from, string $to): bool
    {
        return $from !== null && in_array($to, self::transitions()[$from] ?? [], true);
    }
}
