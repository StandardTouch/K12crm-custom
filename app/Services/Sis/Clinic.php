<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Models\Sis\ClinicVisit;
use App\Models\Sis\Immunization;
use App\Models\Sis\MedicationPermission;
use App\Models\Student;
use App\Models\User;
use App\Services\Messaging;
use Illuminate\Support\Carbon;

/**
 * Clinic (SIS-29): visits, medication given, guardian medication permissions and immunization records.
 * Required vaccines come from the school setting sis.immunizations_required, else a default list.
 * Guardian notification uses Messaging on the family's preferred channel, only when sis.clinic.notify_guardians is on.
 */
class Clinic
{
    /** Default list when a school has not set its own. Not checked against any health authority. */
    public const DEFAULT_REQUIRED = ['MMR', 'Varicella', 'Hepatitis B'];

    /** @return list<string> */
    public static function requiredImmunizations(?School $school): array
    {
        $saved = $school?->setting('sis.immunizations_required');

        return is_array($saved) && $saved !== [] ? array_values(array_map('strval', $saved)) : self::DEFAULT_REQUIRED;
    }

    /**
     * Required vaccines this student has no current record for (never given, or expired).
     *
     * @return list<string>
     */
    public static function missingImmunizations(Student $student): array
    {
        $today = Carbon::today();
        $school = School::find($student->school_id);
        $records = Immunization::where('student_id', $student->id)->get();

        return collect(self::requiredImmunizations($school))->reject(function (string $vaccine) use ($records, $today) {
            return $records->contains(fn (Immunization $r) => strcasecmp($r->vaccine, $vaccine) === 0
                && $r->given_on !== null && ($r->expires_on === null || $r->expires_on->gte($today)));
        })->values()->all();
    }

    /** @param  array<string, mixed>  $data */
    public static function addVisit(Student $student, array $data, User $by): ClinicVisit
    {
        Sis::assertEnabled();
        $visit = ClinicVisit::create([
            'student_id' => $student->id, 'visited_at' => $data['visited_at'], 'reason' => $data['reason'],
            'treatment' => $data['treatment'] ?? null, 'medication_given' => $data['medication_given'] ?? null,
            'sent_home' => (bool) ($data['sent_home'] ?? false), 'nurse_id' => $by->id,
        ]);
        SisAudit::record('clinic.visit', $student, null, ['visit_id' => $visit->id, 'sent_home' => $visit->sent_home], 'ui', $by);

        if (Clinic::notifyEnabled($student)) {
            self::notifyGuardian($visit, $student, $by);
        }

        return $visit;
    }

    public static function notifyEnabled(Student $student): bool
    {
        return (bool) School::find($student->school_id)?->setting('sis.clinic.notify_guardians', false);
    }

    /** Sends one message to the family's preferred channel. Retries never send twice. */
    public static function notifyGuardian(ClinicVisit $visit, Student $student, User $by): void
    {
        $family = $student->family;
        if (! $family) {
            return;
        }
        $channel = $family->preferred_channel ?: 'email';
        $to = in_array($channel, ['whatsapp', 'sms'], true) ? $family->primary_phone : $family->primary_email;
        if (! $to) {
            return;
        }
        $body = __('sis_wellbeing.notify_body', ['name' => $student->fullName(), 'time' => $visit->visited_at->format('d M Y H:i')]);
        Messaging::send($channel, $student, $to, __('sis_wellbeing.notify_subject'), $body, 'clinic:visit:'.$visit->id.':notify', $by->id, purpose: Messaging::TRANSACTIONAL);
        $visit->update(['guardian_notified_at' => now()]);
    }

    /** @param  array<string, mixed>  $data */
    public static function addMedication(Student $student, array $data, User $by): MedicationPermission
    {
        Sis::assertEnabled();
        $permission = MedicationPermission::create([
            'student_id' => $student->id, 'guardian_id' => $data['guardian_id'] ?? null, 'medication' => $data['medication'],
            'dose' => $data['dose'] ?? null, 'signed_on' => $data['signed_on'], 'valid_until' => $data['valid_until'] ?? null,
        ]);
        SisAudit::record('clinic.medication_permission', $student, null, ['permission_id' => $permission->id], 'ui', $by);

        return $permission;
    }

    /** @param  array<string, mixed>  $data */
    public static function addImmunization(Student $student, array $data, User $by): Immunization
    {
        Sis::assertEnabled();
        $record = Immunization::create([
            'student_id' => $student->id, 'vaccine' => $data['vaccine'], 'given_on' => $data['given_on'] ?? null,
            'expires_on' => $data['expires_on'] ?? null, 'notes' => $data['notes'] ?? null,
        ]);
        SisAudit::record('clinic.immunization', $student, null, ['immunization_id' => $record->id, 'vaccine' => $record->vaccine], 'ui', $by);

        return $record;
    }
}
