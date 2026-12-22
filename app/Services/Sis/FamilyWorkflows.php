<?php

namespace App\Services\Sis;

use App\Exceptions\NoAccess;
use App\Models\Guardian;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\ConferenceEvent;
use App\Models\Sis\ConferenceSlot;
use App\Models\Sis\ConsentForm;
use App\Models\Sis\ConsentResponse;
use App\Models\Sis\DocumentRequest;
use App\Models\Sis\SchoolLetter;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Models\User;
use App\Services\AppointmentReminders;
use App\Services\MessageTemplates;
use App\Services\Pdf;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Family workflows (SIS-30): parent-teacher conference bookings, consent forms, school letters and document
 * requests. Every family action checks the record rule first (SisPolicy: the guardian may see the child).
 */
class FamilyWorkflows
{
    /**
     * A teacher publishes conference slots for an event. Only sis_families.edit may publish for other
     * teachers; a teacher with view may publish slots for themselves.
     *
     * @param  list<array{teacher_id: int, starts_at: string, ends_at: string, room?: ?string}>  $slots
     */
    public static function publishEvent(string $title, string $date, array $slots, User $by): ConferenceEvent
    {
        Sis::assertEnabled();
        if (! $by->can('sis_families.edit')) {
            foreach ($slots as $slot) {
                if ((int) $slot['teacher_id'] !== $by->id) {
                    throw new NoAccess('sis_families.edit');
                }
            }
        }

        $event = ConferenceEvent::create(['title' => mb_substr($title, 0, 120), 'event_date' => $date, 'is_demo' => false]);
        foreach ($slots as $slot) {
            ConferenceSlot::create([
                'event_id' => $event->id, 'teacher_id' => (int) $slot['teacher_id'],
                'starts_at' => $slot['starts_at'], 'ends_at' => $slot['ends_at'],
                'room' => isset($slot['room']) ? mb_substr((string) $slot['room'], 0, 40) : null, 'is_demo' => false,
            ]);
        }

        return $event;
    }

    /** Upcoming, unbooked-or-booked-by-this-child slots with a teacher who teaches the child today. */
    public static function slotsFor(Student $student): Collection
    {
        $today = Carbon::now(AttendanceSchemes::timezone())->toDateString();
        $teachers = self::teachersOf($student, $today);

        return ConferenceSlot::with('event:id,title,event_date', 'teacher:id,name')
            ->whereIn('teacher_id', $teachers)
            ->whereHas('event', fn ($q) => $q->whereDate('event_date', '>=', $today))
            ->orderBy('id')->get();
    }

    /** Teachers of a student on a date: section homeroom and teaching staff, and class group teachers. */
    public static function teachersOf(Student $student, string $date): array
    {
        $sectionIds = SectionPlacement::onDate($date)->where('student_id', $student->id)->pluck('section_id');
        $groupIds = ClassGroupMember::onDate($date)->where('student_id', $student->id)->pluck('class_group_id');

        return StaffAssignment::onDate($date)
            ->where(fn ($q) => $q->whereIn('section_id', $sectionIds)->orWhereIn('class_group_id', $groupIds))
            ->pluck('user_id')->unique()->values()->all();
    }

    /** A guardian books one slot for one child. One booking per child per event. */
    public static function book(ConferenceSlot $slot, Student $student, Guardian $guardian): ConferenceSlot
    {
        Sis::assertEnabled();
        if (! SisPolicy::canSeeStudent($guardian, $student)) {
            throw new NoAccess('guardian.view');
        }

        return DB::transaction(function () use ($slot, $student, $guardian) {
            $locked = ConferenceSlot::whereKey($slot->id)->lockForUpdate()->firstOrFail();
            if ($locked->booked_at !== null) {
                throw new SisRuleException(__('sis_families.error_slot_taken'));
            }
            $teachers = self::teachersOf($student, $locked->event->event_date->toDateString());
            if (! in_array($locked->teacher_id, $teachers, true)) {
                throw new SisRuleException(__('sis_families.error_not_their_teacher'));
            }
            $already = ConferenceSlot::where('event_id', $locked->event_id)->where('student_id', $student->id)->exists();
            if ($already) {
                throw new SisRuleException(__('sis_families.error_already_booked'));
            }

            $locked->forceFill(['student_id' => $student->id, 'guardian_id' => $guardian->id, 'booked_at' => now()])->save();
            SisAudit::record('conference.book', $locked, null, ['student_id' => $student->id], 'ui');

            return $locked;
        });
    }

    /** Creates a consent form for an audience and one pending response per student in it. */
    public static function createConsent(array $data, User $by): ConsentForm
    {
        Sis::assertEnabled();
        $form = ConsentForm::create([
            'title' => mb_substr((string) $data['title'], 0, 120), 'body_en' => (string) $data['body_en'],
            'body_ar' => ! empty($data['body_ar']) ? $data['body_ar'] : null,
            'audience_type' => $data['audience_type'], 'audience_ids' => $data['audience_ids'] ?? [],
            'due_on' => $data['due_on'] ?? null, 'status' => 'open', 'created_by' => $by->id, 'is_demo' => false,
        ]);
        foreach (Notices::studentIds($form->audience_type, $form->audience_ids ?? []) as $studentId) {
            ConsentResponse::firstOrCreate(['form_id' => $form->id, 'student_id' => $studentId], ['status' => 'pending']);
        }

        return $form;
    }

    /**
     * A guardian signs (typed name and the checkbox are required) or declines. Stores the time and IP.
     */
    public static function answer(ConsentResponse $response, Guardian $guardian, string $decision, ?string $typedName, ?string $ip): ConsentResponse
    {
        Sis::assertEnabled();
        $student = Student::findOrFail($response->student_id);
        if (! SisPolicy::canSeeStudent($guardian, $student)) {
            throw new NoAccess('guardian.view');
        }
        if ($response->status !== 'pending') {
            throw new SisRuleException(__('sis_families.error_already_answered'));
        }

        if ($decision === 'signed') {
            $name = trim((string) $typedName);
            if (mb_strlen($name) < 2) {
                throw new SisRuleException(__('sis_families.error_name_needed'));
            }
            $response->forceFill(['status' => 'signed', 'signed_name' => mb_substr($name, 0, 120)]);
        } else {
            $response->forceFill(['status' => 'declined', 'signed_name' => null]);
        }

        $response->forceFill(['guardian_id' => $guardian->id, 'signed_at' => now(), 'signed_ip' => $ip])->save();
        SisAudit::record('consent.'.$decision, $response, ['status' => 'pending'], ['status' => $response->status], 'ui');

        return $response;
    }

    /**
     * Chases pending consents: one message per guardian per response per day, and at most once every three days.
     */
    public static function chase(ConsentForm $form): int
    {
        Sis::assertEnabled();
        $sent = 0;
        $today = now()->toDateString();
        foreach ($form->responses()->where('status', 'pending')->get() as $response) {
            if ($response->last_chased_at && $response->last_chased_at->gt(now()->subDays(3))) {
                continue;
            }
            $student = Student::find($response->student_id);
            $title = $form->title;
            foreach (Notices::guardiansFor(collect([$student->id]))->unique(fn ($row) => $row[0]->id) as [$guardian]) {
                $family = $guardian->family;
                $channel = $family ? Notices::alertChannel($family) : 'email';
                if (Notices::addressFor($channel, $guardian, null) === null) {
                    $channel = 'email';
                }
                $m = MessageTemplates::forRecipient('sis.consent.reminder', ['consent.title' => $title, 'student.name' => $student->fullName(), 'family.name' => $family?->name ?? ''], $family ?? $guardian);
                Notices::deliver('consent', $channel, $guardian, $student->id, null, $m['subject'], $m['body'], 'consent:'.$response->id.':'.$today.':'.$guardian->id);
                $sent++;
            }
            $response->forceFill(['last_chased_at' => now()])->save();
        }

        return $sent;
    }

    /** Issues one letter per student, in English and Arabic. */
    public static function issueLetter(array $data, User $by): int
    {
        Sis::assertEnabled();
        $count = 0;
        foreach (Notices::studentIds($data['audience_type'], $data['audience_ids'] ?? []) as $studentId) {
            SchoolLetter::create([
                'student_id' => $studentId, 'title' => mb_substr((string) $data['title'], 0, 120),
                'body_en' => (string) $data['body_en'], 'body_ar' => ! empty($data['body_ar']) ? $data['body_ar'] : null,
                'issued_on' => $data['issued_on'] ?? Carbon::now(AttendanceSchemes::timezone())->toDateString(),
                'created_by' => $by->id, 'is_demo' => false,
            ]);
            $count++;
        }

        return $count;
    }

    /** The letter as a PDF, bilingual. Arabic is shaped by the Pdf service. */
    public static function letterPdf(SchoolLetter $letter): string
    {
        return Pdf::bytes('pdf.sis-letter', [
            'letter' => $letter,
            'student' => $letter->student,
            'title' => Pdf::shape($letter->title),
            'bodyEn' => $letter->body_en,
            'bodyAr' => $letter->body_ar ? Pdf::shape($letter->body_ar) : null,
            'issuedOn' => $letter->issued_on->format('d M Y'),
        ]);
    }

    /** Asks each student's family for a file. */
    public static function requestDocument(array $data, User $by): int
    {
        Sis::assertEnabled();
        $count = 0;
        foreach (Notices::studentIds($data['audience_type'], $data['audience_ids'] ?? []) as $studentId) {
            DocumentRequest::create([
                'student_id' => $studentId, 'title' => mb_substr((string) $data['title'], 0, 120),
                'instructions' => $data['instructions'] ?? null, 'due_on' => $data['due_on'] ?? null,
                'status' => 'requested', 'created_by' => $by->id, 'is_demo' => false,
            ]);
            $count++;
        }

        return $count;
    }

    /** A guardian uploads the requested file. Stored on the private disk, under the school's folder. */
    public static function upload(DocumentRequest $request, Guardian $guardian, UploadedFile $file): DocumentRequest
    {
        Sis::assertEnabled();
        $student = Student::findOrFail($request->student_id);
        if (! SisPolicy::canSeeStudent($guardian, $student)) {
            throw new NoAccess('guardian.view');
        }
        if ($request->status === 'cancelled') {
            throw new SisRuleException(__('sis_families.error_cancelled'));
        }

        $path = $file->store('sis/documents/'.Tenant::id(), 'local');
        $request->forceFill([
            'status' => 'uploaded', 'file_path' => $path, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'uploaded_at' => now(), 'guardian_id' => $guardian->id,
        ])->save();

        return $request;
    }
}
