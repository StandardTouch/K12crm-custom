<?php

namespace App\Services\Sis;

use App\Models\Sis\BehaviourRecord;
use App\Models\Sis\SupportPlan;
use App\Models\Sis\SupportPlanAccess;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Behaviour (SIS-27) and learning support plans (SIS-26).
 *  - Behaviour: sis_behaviour.view (teachers too). Writes need sis_behaviour.edit.
 *  - Support plans: the whole plan goes to sis_support.view and to named specialists (access list). Anyone else who
 *    may see the student (sis_students.view) gets the accommodations only.
 */
class Wellbeing
{
    public const KINDS = ['incident', 'commendation', 'intervention', 'family_contact', 'referral'];

    public const CHANNELS = ['whatsapp', 'sms', 'email', 'phone', 'in_person'];

    /** @return array{records: Collection, points: int} */
    public static function behaviour(Student $student): array
    {
        Sis::assertEnabled();
        $records = BehaviourRecord::where('student_id', $student->id)->orderByDesc('occurred_on')->orderByDesc('id')->limit(200)->get();

        return ['records' => $records, 'points' => (int) BehaviourRecord::where('student_id', $student->id)->sum('points')];
    }

    /** @param  array<string, mixed>  $data */
    public static function addBehaviour(Student $student, array $data, User $by): BehaviourRecord
    {
        Sis::assertEnabled();
        $record = BehaviourRecord::create([
            'student_id' => $student->id, 'kind' => $data['kind'], 'occurred_on' => $data['occurred_on'],
            'points' => (int) ($data['points'] ?? 0), 'description' => $data['description'], 'actions' => $data['actions'] ?? null,
            'family_contacted' => (bool) ($data['family_contacted'] ?? false), 'contact_channel' => $data['contact_channel'] ?? null,
            'reported_by' => $by->id,
        ]);
        // The audit row keeps the kind and points only. Descriptions stay in the record.
        SisAudit::record('behaviour.record', $student, null, ['record_id' => $record->id, 'kind' => $record->kind, 'points' => $record->points], 'ui', $by);

        return $record;
    }

    /**
     * How much of the support plan this viewer may see: full, accommodations, or null (not at all).
     */
    public static function supportLevel(User $viewer, Student $student): ?string
    {
        if (! SisPolicy::canSeeStudent($viewer, $student)) {
            return null;
        }
        if ($viewer->can('sis_support.view') || self::isNamedSpecialist($viewer, $student)) {
            return 'full';
        }

        return $viewer->can('sis_students.view') ? 'accommodations' : null;
    }

    public static function activePlan(Student $student): ?SupportPlan
    {
        return SupportPlan::where('student_id', $student->id)->where('status', 'active')->orderByDesc('id')->first();
    }

    /** The plan as this viewer may see it. Null when there is no plan or the viewer may not see it. */
    public static function planFor(User $viewer, Student $student): ?array
    {
        $level = self::supportLevel($viewer, $student);
        $plan = $level ? self::activePlan($student) : null;
        if (! $plan) {
            return null;
        }

        $full = [
            'id' => $plan->id,
            'accommodations' => $plan->accommodations,
            'needs' => $level === 'full' ? $plan->needs : null,
            'goals' => $level === 'full' ? ($plan->goals ?? []) : null,
            'schedule' => $level === 'full' ? $plan->schedule : null,
            'reviewOn' => $level === 'full' ? $plan->review_on?->toDateString() : null,
            'outcomes' => $level === 'full' ? $plan->outcomes : null,
        ];

        return ['level' => $level] + $full;
    }

    /** @param  array<string, mixed>  $data */
    public static function saveSupportPlan(Student $student, array $data, User $by): SupportPlan
    {
        Sis::assertEnabled();
        $fields = ['needs', 'accommodations', 'goals', 'schedule', 'review_on', 'outcomes'];
        $plan = self::activePlan($student);
        $before = $plan ? array_intersect_key($plan->getAttributes(), array_flip($fields)) : [];
        $values = array_intersect_key($data, array_flip($fields));

        if (! $plan) {
            $plan = SupportPlan::create(['student_id' => $student->id, 'status' => 'active', 'created_by' => $by->id] + $values);
        } else {
            $plan->update($values);
        }

        // The audit names the fields that changed, never their text.
        $after = array_intersect_key($plan->refresh()->getAttributes(), array_flip($fields));
        $changed = array_values(array_filter($fields, fn (string $f) => ($before[$f] ?? null) !== ($after[$f] ?? null)));
        SisAudit::record('support.save', $student, null, ['plan_id' => $plan->id, 'changed' => $changed], 'ui', $by);

        return $plan;
    }

    public static function grantSupportAccess(Student $student, int $userId, User $by): void
    {
        Sis::assertEnabled();
        $plan = self::activePlan($student) ?? throw new SisRuleException(__('sis_wellbeing.error_no_plan'));
        SupportPlanAccess::firstOrCreate(['plan_id' => $plan->id, 'user_id' => $userId]);
        SisAudit::record('support.access_granted', $student, null, ['plan_id' => $plan->id, 'user_id' => $userId], 'ui', $by);
    }

    public static function revokeSupportAccess(Student $student, int $userId, User $by): void
    {
        Sis::assertEnabled();
        $plan = self::activePlan($student);
        if ($plan) {
            SupportPlanAccess::where('plan_id', $plan->id)->where('user_id', $userId)->delete();
            SisAudit::record('support.access_revoked', $student, null, ['plan_id' => $plan->id, 'user_id' => $userId], 'ui', $by);
        }
    }

    private static function isNamedSpecialist(User $viewer, Student $student): bool
    {
        $plan = self::activePlan($student);

        return $plan !== null && SupportPlanAccess::where('plan_id', $plan->id)->where('user_id', $viewer->id)->exists();
    }
}
