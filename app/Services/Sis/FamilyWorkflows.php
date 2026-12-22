<?php

namespace App\Services\Sis;

use App\Exceptions\NoAccess;
use App\Jobs\Sis\MessageFamilies;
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
use App\Notifications\Sis\ConferenceBookingChanged;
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
            ->whereHas('event', fn ($q) => $q->whereNull('cancelled_at')->whereDate('event_date', '>=', $today))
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

        $booked = DB::transaction(function () use ($slot, $student, $guardian) {
            $locked = ConferenceSlot::whereKey($slot->id)->lockForUpdate()->firstOrFail();
            if ($locked->booked_at !== null) {
                throw new SisRuleException(__('sis_families.error_slot_taken'));
            }
            if ($locked->event->cancelled_at) {
                throw new SisRuleException(__('sis_families.error_event_cancelled'));
            }
            if (self::slotStart($locked)->isPast()) {
                throw new SisRuleException(__('sis_families.error_slot_past'));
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

        $booked->loadMissing('event', 'teacher');
        $booked->teacher?->notify(new ConferenceBookingChanged($booked, 'booked'));
        Notices::messageGuardian($guardian, $student->id, 'conference', 'sis_conference_booked',
            ['student.names' => $student->fullName()] + self::conferenceValues($booked, $booked->event),
            'conference:'.$booked->id.':booked:'.$booked->booked_at->timestamp);

        return $booked;
    }

    private static function slotStart(ConferenceSlot $slot): Carbon
    {
        return Carbon::parse($slot->event->event_date->toDateString().' '.$slot->starts_at, AttendanceSchemes::timezone());
    }

    /** @return array<string, string> */
    private static function conferenceValues(ConferenceSlot $slot, ConferenceEvent $event, string $reason = ''): array
    {
        return [
            'conference.title' => $event->title,
            'conference.when' => $event->event_date->toDateString().' '.substr((string) $slot->starts_at, 0, 5),
            'conference.teacher' => (string) $slot->teacher?->name,
            'conference.reason' => $reason,
        ];
    }

    /** A guardian cancels their child's booking before the school's cut-off. */
    public static function cancelBooking(ConferenceSlot $slot, Student $student, Guardian $guardian): void
    {
        Sis::assertEnabled();
        if (! SisPolicy::canSeeStudent($guardian, $student)) {
            throw new NoAccess('guardian.view');
        }
        $slot = DB::transaction(function () use ($slot, $student) {
            $locked = ConferenceSlot::whereKey($slot->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->student_id !== $student->id) {
                throw new SisRuleException(__('sis_families.error_not_your_booking'));
            }
            $hours = self::cancelHours();
            if (now()->gt(self::slotStart($locked)->subHours($hours))) {
                throw new SisRuleException(__('sis_families.error_cancel_too_late', ['hours' => $hours]));
            }
            $locked->forceFill(['student_id' => null, 'guardian_id' => null, 'booked_at' => null, 'reminded_at' => null])->save();
            SisAudit::record('conference.cancel', $locked, ['student_id' => $student->id], ['student_id' => null], 'parent');

            return $locked;
        });
        $slot->loadMissing('event', 'teacher');
        $slot->teacher?->notify(new ConferenceBookingChanged($slot, 'cancelled'));
    }

    public static function cancelHours(): int
    {
        return (int) Tenant::school()->setting('sis.families.conference_cancel_hours', 24);
    }

    /** True while a parent may still cancel this booking online. */
    public static function canCancel(ConferenceSlot $slot): bool
    {
        return now()->lte(self::slotStart($slot)->subHours(self::cancelHours()));
    }

    /** @param  array{title: string, event_date: string}  $data */
    public static function updateEvent(ConferenceEvent $event, array $data, User $by): ConferenceEvent
    {
        Sis::assertEnabled();
        if ($event->cancelled_at) {
            throw new SisRuleException(__('sis_families.error_event_cancelled'));
        }
        $before = ['title' => $event->title, 'date' => $event->event_date->toDateString()];
        $event->forceFill(['title' => mb_substr($data['title'], 0, 120), 'event_date' => $data['event_date']])->save();
        SisAudit::record('conference.event_update', $event, $before, ['title' => $event->title, 'date' => $data['event_date']], 'ui', $by);

        if ($before['date'] !== $data['event_date']) {
            foreach ($event->slots()->with('teacher', 'student', 'guardian')->whereNotNull('booked_at')->get() as $slot) {
                if (! $slot->guardian || ! $slot->student) {
                    continue;
                }
                // A moved booking is reminded again.
                $slot->forceFill(['reminded_at' => null])->save();
                Notices::messageStudentsFamilies('conference', 'sis_conference_changed', [$slot->student_id],
                    self::conferenceValues($slot, $event), 'confevent:'.$event->id.':date:'.$data['event_date'].':slot:'.$slot->id);
            }
        }

        return $event;
    }

    public static function cancelEvent(ConferenceEvent $event, string $reason, User $by): void
    {
        Sis::assertEnabled();
        if ($event->cancelled_at) {
            throw new SisRuleException(__('sis_families.error_event_cancelled'));
        }
        $event->forceFill(['cancelled_at' => now(), 'cancel_reason' => $reason])->save();
        SisAudit::record('conference.event_cancel', $event, null, ['reason' => $reason], 'ui', $by);

        $slots = $event->slots()->with('teacher', 'event')->get();
        foreach ($slots->whereNotNull('booked_at') as $slot) {
            Notices::messageStudentsFamilies('conference', 'sis_conference_cancelled', [$slot->student_id],
                self::conferenceValues($slot, $event, $reason), 'confevent:'.$event->id.':cancelled:slot:'.$slot->id);
        }
        foreach ($slots->unique('teacher_id') as $slot) {
            $slot->teacher?->notify(new ConferenceBookingChanged($slot, 'event_cancelled'));
        }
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
        $studentIds = Notices::studentIds($form->audience_type, $form->audience_ids ?? []);
        foreach ($studentIds as $studentId) {
            ConsentResponse::firstOrCreate(['form_id' => $form->id, 'student_id' => $studentId], ['status' => 'pending']);
        }
        if ($studentIds->isNotEmpty()) {
            MessageFamilies::dispatch(Tenant::id(), 'consent', 'sis_consent_requested', $studentIds->all(),
                ['consent.title' => $form->title, 'consent.due' => $form->due_on?->toDateString() ?? ''], 'consent:new:'.$form->id);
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
        $ids = $studentIds = [];
        foreach (Notices::studentIds($data['audience_type'], $data['audience_ids'] ?? []) as $studentId) {
            $studentIds[] = $studentId;
            $ids[] = SchoolLetter::create([
                'student_id' => $studentId, 'title' => mb_substr((string) $data['title'], 0, 120),
                'body_en' => (string) $data['body_en'], 'body_ar' => ! empty($data['body_ar']) ? $data['body_ar'] : null,
                'issued_on' => $data['issued_on'] ?? Carbon::now(AttendanceSchemes::timezone())->toDateString(),
                'created_by' => $by->id, 'is_demo' => false,
            ])->id;
            $count++;
        }
        if ($ids) {
            MessageFamilies::dispatch(Tenant::id(), 'letter', 'sis_letter_issued', $studentIds,
                ['letter.title' => mb_substr((string) $data['title'], 0, 120)], 'letter:new:'.min($ids).'-'.max($ids));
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
        $ids = $studentIds = [];
        foreach (Notices::studentIds($data['audience_type'], $data['audience_ids'] ?? []) as $studentId) {
            $studentIds[] = $studentId;
            $ids[] = DocumentRequest::create([
                'student_id' => $studentId, 'title' => mb_substr((string) $data['title'], 0, 120),
                'instructions' => $data['instructions'] ?? null, 'due_on' => $data['due_on'] ?? null,
                'status' => 'requested', 'created_by' => $by->id, 'is_demo' => false,
            ])->id;
            $count++;
        }
        if ($ids) {
            MessageFamilies::dispatch(Tenant::id(), 'document', 'sis_document_requested', $studentIds,
                ['document.title' => mb_substr((string) $data['title'], 0, 120), 'document.due' => $data['due_on'] ?? ''], 'docreq:new:'.min($ids).'-'.max($ids));
        }

        return $count;
    }

    /** Staff accept or reject an uploaded file. A rejection is sent to the family with the reason. */
    public static function reviewDocument(DocumentRequest $d, bool $accept, ?string $reason, User $by): DocumentRequest
    {
        Sis::assertEnabled();
        if ($d->status !== 'uploaded') {
            throw new SisRuleException(__('sis_families.error_not_uploaded'));
        }
        $d->forceFill(['status' => $accept ? 'accepted' : 'rejected', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $reason])->save();
        SisAudit::record('document_request.review', $d, ['status' => 'uploaded'], ['status' => $d->status, 'reason' => $reason], 'ui', $by);
        if (! $accept) {
            MessageFamilies::dispatch(Tenant::id(), 'document', 'sis_document_rejected', [$d->student_id],
                ['document.title' => $d->title, 'document.reason' => (string) $reason], 'docreq:'.$d->id.':rej:'.$d->reviewed_at->timestamp);
        }

        return $d;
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
        if ($request->status === 'accepted') {
            throw new SisRuleException(__('sis_families.error_already_accepted'));
        }

        $path = $file->store('sis/documents/'.Tenant::id(), 'local');
        $before = ['status' => $request->status];
        $request->forceFill([
            'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null,
            'status' => 'uploaded', 'file_path' => $path, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'uploaded_at' => now(), 'guardian_id' => $guardian->id,
        ])->save();
        SisAudit::record('document_request.upload', $request, $before, ['status' => 'uploaded', 'guardian_id' => $guardian->id], 'parent', null);

        return $request;
    }
}
