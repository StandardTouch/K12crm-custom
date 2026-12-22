<?php

namespace App\Services\Sis;

use App\Models\Sis\BehaviourRecord;
use App\Models\Sis\ClinicVisit;
use App\Models\Sis\Immunization;
use App\Models\Sis\MedicationPermission;
use App\Models\Sis\SafeguardingCase;
use App\Models\Sis\SupportPlanAccess;
use App\Models\Student;
use App\Models\User;
use App\Support\Tenant;

/** What each wellbeing sub-tab shows one viewer for one student. Used by the Wellbeing page and the student tab. */
class WellbeingViews
{
    /** @return array<string, mixed> */
    public static function behaviour(User $user, Student $student): array
    {
        $b = Wellbeing::behaviour($student);

        return [
            'records' => $b['records']->map(fn (BehaviourRecord $r) => [
                'id' => $r->id, 'kind' => $r->kind, 'occurredOn' => $r->occurred_on?->toDateString(), 'points' => $r->points,
                'description' => $r->description, 'actions' => $r->actions, 'familyContacted' => (bool) $r->family_contacted,
                'channel' => $r->contact_channel, 'voided' => (bool) $r->voided_at, 'voidReason' => $r->void_reason,
            ])->values(),
            'points' => $b['points'],
            'canEdit' => (bool) $user->can('sis_behaviour.edit'),
        ];
    }

    /** @return array<string, mixed> */
    public static function support(User $user, Student $student): array
    {
        $level = Wellbeing::supportLevel($user, $student);
        $plan = Wellbeing::planFor($user, $student);
        $plainPlan = $level === 'full' ? Wellbeing::activePlan($student) : null;
        $canEdit = (bool) $user->can('sis_support.edit');

        return [
            'level' => $level,
            'plan' => $plan,
            'goals' => $plainPlan ? collect($plainPlan->goals ?? [])->pluck('goal')->implode("\n") : '',
            'access' => $canEdit && $plainPlan
                ? SupportPlanAccess::with('user:id,name')->where('plan_id', $plainPlan->id)->get()
                    ->map(fn (SupportPlanAccess $a) => ['id' => $a->user_id, 'name' => $a->user?->name])->values()
                : [],
            'canEdit' => $canEdit,
        ];
    }

    /** @return array<string, mixed>|null */
    public static function safeguarding(User $user, Student $student): ?array
    {
        if (! Safeguarding::canView($user)) {
            return null;
        }

        return [
            'cases' => Safeguarding::casesFor($user, $student)->map(fn (SafeguardingCase $c) => [
                'id' => $c->id, 'ref' => $c->ref_no, 'category' => $c->category, 'status' => $c->status,
                'openedOn' => $c->opened_on?->toDateString(), 'lead' => $c->lead?->name, 'summary' => $c->summary,
                'entries' => $c->entries->map(fn ($e) => [
                    'id' => $e->id, 'kind' => $e->kind, 'occurredAt' => $e->occurred_at?->format('Y-m-d H:i'), 'body' => $e->body,
                    'reviewOn' => $e->review_on?->toDateString(),
                ])->values(),
            ])->values(),
            'canEdit' => (bool) $user->can('sis_safeguarding.edit'),
        ];
    }

    /** @return array<string, mixed>|null */
    public static function clinic(User $user, Student $student): ?array
    {
        if (! $user->can('sis_clinic.view')) {
            return null;
        }
        $visits = ClinicVisit::where('student_id', $student->id)->orderByDesc('visited_at')->limit(100)->get();
        $medication = MedicationPermission::with('guardian:id,name')->where('student_id', $student->id)->orderByDesc('signed_on')->get();
        $immunizations = Immunization::where('student_id', $student->id)->orderByDesc('given_on')->get();
        $school = Tenant::school();

        return [
            'visits' => $visits->map(fn ($v) => [
                'id' => $v->id, 'visitedAt' => $v->visited_at?->format('Y-m-d H:i'), 'reason' => $v->reason, 'treatment' => $v->treatment,
                'medicationGiven' => $v->medication_given, 'sentHome' => (bool) $v->sent_home, 'notified' => $v->guardian_notified_at !== null,
            ])->values(),
            'medication' => $medication->map(fn ($m) => [
                'id' => $m->id, 'medication' => $m->medication, 'dose' => $m->dose, 'guardian' => $m->guardian?->name,
                'signedOn' => $m->signed_on?->toDateString(), 'validUntil' => $m->valid_until?->toDateString(),
            ])->values(),
            'immunizations' => $immunizations->map(fn ($i) => [
                'id' => $i->id, 'vaccine' => $i->vaccine, 'givenOn' => $i->given_on?->toDateString(), 'expiresOn' => $i->expires_on?->toDateString(),
            ])->values(),
            'required' => Clinic::requiredImmunizations($school),
            'missing' => Clinic::missingImmunizations($student),
            'notifyOn' => Clinic::notifyEnabled($student),
            'guardians' => $student->guardians()->get(['guardians.id', 'guardians.name'])->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values(),
            'canEdit' => (bool) $user->can('sis_clinic.edit'),
        ];
    }
}
