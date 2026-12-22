<?php

namespace App\Services\Sis;

use App\Exceptions\NoAccess;
use App\Models\Sis\EscalationContact;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\PickupPerson;
use App\Models\Sis\PickupRelease;
use App\Models\Sis\SafetyIncident;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Models\User;
use App\Notifications\Sis\IncidentEscalated;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        return PickupPerson::where('student_id', $student->id)->orderBy('name')->get()->map(fn (PickupPerson $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'relation' => $p->relation,
            'phone' => $p->phone,
            'idMasked' => $p->id_number ? '…'.substr($p->id_number, -4) : null,
            'photo' => $p->photo_path ? '/safety/pickup/'.$p->id.'/photo' : null,
            'validFrom' => $p->valid_from?->toDateString(),
            'validTo' => $p->valid_to?->toDateString(),
            'validToday' => self::validToday($p),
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
        self::assertTarget($data['escalated_to'] ?? null, $restricted);
        $incident = SafetyIncident::create([
            'student_id' => $student->id, 'occurred_at' => $data['occurred_at'], 'type' => $data['type'],
            'description' => $data['description'], 'actions' => $data['actions'] ?? null, 'restricted' => $restricted,
            'reported_by' => $by->id,
        ]);
        // The audit row names the type and the restriction only. The description stays in the restricted log.
        SisAudit::record('safety.incident', $student, null, ['incident_id' => $incident->id, 'type' => $incident->type, 'restricted' => $restricted], 'ui', $by);

        self::escalate($incident, $data['escalated_to'] ?? null, $by);
        if (! empty($data['notify_parent']) && in_array($incident->type, ['injury', 'illness'], true) && ! $incident->restricted) {
            self::notifyParent($incident, $by);
        }

        return $incident;
    }

    /** Only staff who can open the incident may be asked to deal with it. */
    public static function canBeEscalatedTo(User $u, bool $restricted): bool
    {
        return $restricted
            ? (bool) $u->can('sis_safeguarding.view')
            : (bool) ($u->can('sis_safety.edit') || $u->can('sis_safeguarding.view'));
    }

    private static function assertTarget(mixed $userId, bool $restricted): ?User
    {
        if (! $userId) {
            return null;
        }
        $user = User::find($userId);
        if (! $user || ! self::canBeEscalatedTo($user, $restricted)) {
            throw new SisRuleException(__('sis_safety.error_escalate_target'));
        }

        return $user;
    }

    private static function escalate(SafetyIncident $i, mixed $userId, User $by): void
    {
        if (! $userId || (int) $userId === (int) $i->escalated_to) {
            return;
        }
        $user = self::assertTarget($userId, (bool) $i->restricted);
        $i->forceFill(['escalated_to' => $user->id, 'escalated_at' => now(), 'escalation_acknowledged_at' => null])->save();
        $user->notify(new IncidentEscalated($i));
    }

    public static function notifyParent(SafetyIncident $i, User $by): void
    {
        Sis::assertEnabled();
        if ($i->restricted || ! in_array($i->type, ['injury', 'illness'], true)) {
            throw new SisRuleException(__('sis_safety.error_parent_notice'));
        }
        Notices::messageStudentsFamilies('incident', 'sis_incident_parent', [$i->student_id],
            ['incident.date' => $i->occurred_at->toDateString()] + Notices::label('incident.type', 'sis_safety.type.'.$i->type), 'incident:'.$i->id);
        $i->forceFill(['parent_notified_at' => $i->parent_notified_at ?? now()])->save();
        SisAudit::record('safety.incident_parent_notice', $i->student, null, ['incident_id' => $i->id], 'ui', $by);
    }

    /** @param  array<string, mixed>  $data */
    public static function updateIncident(SafetyIncident $i, array $data, User $by): SafetyIncident
    {
        Sis::assertEnabled();
        if ($i->status === 'closed') {
            throw new SisRuleException(__('sis_safety.error_incident_closed'));
        }
        $restricted = (bool) $i->restricted || $data['type'] === 'safeguarding';
        $target = $data['escalated_to'] ?? $i->escalated_to;
        self::assertTarget($data['escalated_to'] ?? null, $restricted);
        $i->fill(['type' => $data['type'], 'description' => $data['description'], 'actions' => $data['actions'] ?? null, 'restricted' => $restricted])->save();
        $fields = array_values(array_diff(array_keys($i->getChanges()), ['updated_at']));
        self::escalate($i, $target, $by);
        // Field names only, never values.
        SisAudit::record('safety.incident_update', $i->student, null, ['incident_id' => $i->id, 'fields' => $fields], 'ui', $by);

        return $i;
    }

    public static function closeIncident(SafetyIncident $i, string $note, User $by): void
    {
        Sis::assertEnabled();
        if ($i->status === 'closed') {
            throw new SisRuleException(__('sis_safety.error_incident_closed'));
        }
        $i->forceFill(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $by->id, 'close_note' => $note])->save();
        SisAudit::record('safety.incident_close', $i->student, ['status' => 'open'], ['status' => 'closed', 'incident_id' => $i->id, 'reason' => $note], 'ui', $by);
    }

    public static function acknowledgeEscalation(SafetyIncident $i, User $by): void
    {
        Sis::assertEnabled();
        if ((int) $i->escalated_to !== $by->id) {
            throw new NoAccess('sis_safety.view');
        }
        $i->forceFill(['escalation_acknowledged_at' => now()])->save();
        SisAudit::record('safety.incident_ack', $i->student, null, ['incident_id' => $i->id], 'ui', $by);
    }

    public static function setPickupPhoto(PickupPerson $p, UploadedFile $file, User $by): void
    {
        Sis::assertEnabled();
        $old = $p->photo_path;
        $p->forceFill(['photo_path' => $file->store('sis/pickup/'.Tenant::id(), 'local')])->save();
        if ($old) {
            Storage::disk('local')->delete($old);
        }
        SisAudit::record('safety.pickup_photo', $p->student, null, ['pickup_id' => $p->id], 'ui', $by);
    }

    /** @param  array<string, mixed>  $data */
    public static function logRelease(Student $student, array $data, User $by): PickupRelease
    {
        Sis::assertEnabled();
        $personId = $data['pickup_person_id'] ?? null;
        $guardianId = $data['guardian_id'] ?? null;
        $typed = trim((string) ($data['released_to_name'] ?? ''));
        if (count(array_filter([$personId, $guardianId, $typed], fn ($v) => ! empty($v))) !== 1) {
            throw new SisRuleException(__('sis_safety.error_release_choice'));
        }

        if ($personId) {
            $person = PickupPerson::where('student_id', $student->id)->find($personId);
            if (! $person || ! self::validToday($person)) {
                throw new SisRuleException(__('sis_safety.error_pickup_not_valid'));
            }
            $name = $person->name;
        } elseif ($guardianId) {
            $link = StudentGuardian::where('student_id', $student->id)->where('guardian_id', $guardianId)->where('can_pickup', true)->with('guardian')->first();
            if (! $link?->guardian) {
                throw new SisRuleException(__('sis_safety.error_pickup_not_valid'));
            }
            $name = $link->guardian->name;
        } else {
            if (trim((string) ($data['note'] ?? '')) === '') {
                throw new SisRuleException(__('sis_safety.error_release_note'));
            }
            $name = $typed;
        }

        $release = PickupRelease::create([
            'student_id' => $student->id, 'pickup_person_id' => $personId ?: null, 'guardian_id' => $guardianId ?: null,
            'released_to_name' => mb_substr((string) $name, 0, 120), 'released_by' => $by->id, 'released_at' => now(),
            'note' => ($data['note'] ?? null) ?: null,
        ]);
        SisAudit::record('safety.release', $student, null, ['release_id' => $release->id, 'to' => $release->released_to_name], 'ui', $by);

        return $release;
    }

    private static function validToday(PickupPerson $p): bool
    {
        $today = Carbon::today();

        return $p->active && (! $p->valid_from || $p->valid_from->lte($today)) && (! $p->valid_to || $p->valid_to->gte($today));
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
