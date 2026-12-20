<?php

namespace App\Services\Sis;

use App\Models\Sis\EscalationContact;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\PickupPerson;
use App\Models\Sis\SafetyIncident;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Safety records (SIS-16): medical alerts, pickup people, escalation contacts and the restricted incident log.
 *
 * Who sees what:
 *  - Medical alerts: all_staff for anyone who can open the student; teachers also see teachers-level alerts;
 *    medical_only is for the nurse (sis_clinic.view) only.
 *  - Pickup people: anyone with sis_safety.view for the student. The ID number is always masked.
 *  - Incident log: sis_safety.edit or sis_safeguarding.view. A restricted incident is seen only by its reporter
 *    and safeguarding staff.
 */
class Safety
{
    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    public const VISIBLE_TO = ['all_staff', 'teachers', 'medical_only'];

    public const INCIDENT_TYPES = ['injury', 'illness', 'behaviour', 'safeguarding', 'other'];

    public const CONTACT_TYPES = ['medical', 'safeguarding', 'fire', 'general'];

    /** The visible_to levels this viewer may see. */
    public static function levelsFor(User $viewer): array
    {
        if ($viewer->can('sis_clinic.view')) {
            return self::VISIBLE_TO;
        }
        $levels = ['all_staff'];
        if (SisPolicy::seesWholeSchool($viewer) || self::teaches($viewer)) {
            $levels[] = 'teachers';
        }

        return $levels;
    }

    /** Alerts this viewer may see for a student. */
    public static function alertsFor(User $viewer, Student $student): Collection
    {
        Sis::assertEnabled();

        return MedicalAlert::where('student_id', $student->id)->where('active', true)->whereIn('visible_to', self::levelsFor($viewer))
            ->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderBy('id')->get();
    }

    /** Short badges for the student header: severity and condition only. */
    public static function headerAlerts(User $viewer, Student $student): array
    {
        if (! Sis::enabled() || ! $viewer->can('sis_safety.view')) {
            return [];
        }

        return self::alertsFor($viewer, $student)->take(5)->map(fn (MedicalAlert $a) => [
            'id' => $a->id, 'severity' => $a->severity, 'condition' => $a->condition,
        ])->values()->all();
    }

    public static function canSeeIncidents(User $viewer): bool
    {
        return (bool) ($viewer->can('sis_safety.edit') || $viewer->can('sis_safeguarding.view'));
    }

    /** Incidents about this student the viewer may see. */
    public static function incidentsFor(User $viewer, Student $student): Collection
    {
        Sis::assertEnabled();
        if (! self::canSeeIncidents($viewer)) {
            return collect();
        }
        $safeguarding = (bool) $viewer->can('sis_safeguarding.view');

        return SafetyIncident::with('reporter:id,name')->where('student_id', $student->id)
            ->when(! $safeguarding, fn ($q) => $q->where(fn ($w) => $w->where('restricted', false)->orWhere('reported_by', $viewer->id)))
            ->orderByDesc('occurred_at')->limit(100)->get();
    }

    /** Pickup people with the ID number masked, and whether each is valid today. */
    public static function pickupPeopleFor(Student $student): Collection
    {
        Sis::assertEnabled();
        $today = Carbon::today();

        return PickupPerson::where('student_id', $student->id)->orderBy('name')->get()->map(fn (PickupPerson $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'relation' => $p->relation,
            'phone' => $p->phone,
            'idMasked' => $p->id_number ? '…'.substr($p->id_number, -4) : null,
            'photo' => null,
            'validFrom' => $p->valid_from?->toDateString(),
            'validTo' => $p->valid_to?->toDateString(),
            'validToday' => $p->active && (! $p->valid_from || $p->valid_from->lte($today)) && (! $p->valid_to || $p->valid_to->gte($today)),
            'active' => $p->active,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    public static function addAlert(Student $student, array $data, User $by): MedicalAlert
    {
        Sis::assertEnabled();
        $alert = MedicalAlert::create([
            'student_id' => $student->id, 'severity' => $data['severity'], 'condition' => $data['condition'],
            'instructions_en' => $data['instructions_en'] ?? null, 'instructions_ar' => $data['instructions_ar'] ?? null,
            'medication' => $data['medication'] ?? null, 'visible_to' => $data['visible_to'], 'active' => true, 'created_by' => $by->id,
        ]);
        SisAudit::record('safety.alert', $student, null, ['alert_id' => $alert->id, 'severity' => $alert->severity, 'visible_to' => $alert->visible_to], 'ui', $by);

        return $alert;
    }

    public static function resolveAlert(MedicalAlert $alert, User $by): void
    {
        Sis::assertEnabled();
        $alert->update(['active' => false]);
        SisAudit::record('safety.alert_resolved', $alert->student, ['active' => true], ['active' => false, 'alert_id' => $alert->id], 'ui', $by);
    }

    /** @param  array<string, mixed>  $data */
    public static function addPickupPerson(Student $student, array $data, User $by): PickupPerson
    {
        Sis::assertEnabled();
        $person = PickupPerson::create([
            'student_id' => $student->id, 'name' => $data['name'], 'relation' => $data['relation'] ?? null,
            'id_number' => $data['id_number'] ?? null, 'phone' => $data['phone'] ?? null,
            'valid_from' => $data['valid_from'] ?? null, 'valid_to' => $data['valid_to'] ?? null, 'active' => true, 'created_by' => $by->id,
        ]);
        SisAudit::record('safety.pickup_added', $student, null, ['pickup_id' => $person->id, 'name' => $person->name], 'ui', $by);

        return $person;
    }

    public static function deactivatePickupPerson(PickupPerson $person, User $by): void
    {
        Sis::assertEnabled();
        $person->update(['active' => false]);
        SisAudit::record('safety.pickup_removed', $person->student, ['active' => true], ['active' => false, 'pickup_id' => $person->id], 'ui', $by);
    }

    /** @param  array<string, mixed>  $data */
    public static function addIncident(Student $student, array $data, User $by): SafetyIncident
    {
        Sis::assertEnabled();
        $restricted = (bool) ($data['restricted'] ?? false) || $data['type'] === 'safeguarding';
        $incident = SafetyIncident::create([
            'student_id' => $student->id, 'occurred_at' => $data['occurred_at'], 'type' => $data['type'],
            'description' => $data['description'], 'actions' => $data['actions'] ?? null, 'restricted' => $restricted,
            'reported_by' => $by->id, 'escalated_to' => $data['escalated_to'] ?? null,
        ]);
        // The audit row names the type and the restriction only. The description stays in the restricted log.
        SisAudit::record('safety.incident', $student, null, ['incident_id' => $incident->id, 'type' => $incident->type, 'restricted' => $restricted], 'ui', $by);

        return $incident;
    }

    /** Escalation contacts, optionally for one campus (campus rows plus whole-school rows). */
    public static function contacts(?int $campusId = null): Collection
    {
        return EscalationContact::with(['campus:id,name', 'user:id,name'])
            ->when($campusId, fn ($q) => $q->where(fn ($w) => $w->where('campus_id', $campusId)->orWhereNull('campus_id')))
            ->orderBy('type')->orderBy('id')->get();
    }

    private static function teaches(User $viewer): bool
    {
        return (bool) ($viewer->can('sis_attendance.take') || $viewer->can('sis_grades.enter'));
    }
}
