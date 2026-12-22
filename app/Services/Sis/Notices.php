<?php

namespace App\Services\Sis;

use App\Exceptions\NoAccess;
use App\Jobs\SendNotice;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Sis\Enrollment;
use App\Models\Sis\Notice;
use App\Models\Sis\NoticeDelivery;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Models\User;
use App\Services\AppointmentReminders;
use App\Services\MessageTemplates;
use App\Services\Messaging;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * School notices by audience, and the delivery of any message to a guardian, student or staff member.
 * Every send checks contact preferences (opt-outs) and writes one sis_notice_deliveries row. A dedupe key
 * makes a repeated run send nothing twice.
 */
class Notices
{
    public const WIDE_AUDIENCES = ['school', 'campus', 'grade'];

    public const PAID_CHANNELS = ['sms', 'whatsapp'];

    /** Family messages for daily operations. Never put a description or health detail in these. */
    public const FAMILY_TEMPLATES = [
        'sis_report_published' => [
            'en' => ['Report card ready: {{student.names}}', 'Hello {{family.name}}. The {{period.name}} report card for {{student.names}} at {{school.name}} is ready. Please open the parent portal to see it.'],
            'ar' => ['بطاقة التقرير جاهزة: {{student.names}}', 'مرحبًا {{family.name}}. بطاقة تقرير {{period.name}} لـ {{student.names}} في {{school.name}} جاهزة. يرجى فتح بوابة ولي الأمر للاطلاع.'],
        ],
        'sis_document_requested' => [
            'en' => ['Document needed: {{student.names}}', 'Hello {{family.name}}. {{school.name}} needs a document for {{student.names}}: {{document.title}}. Due: {{document.due}}. Please open the parent portal to upload it.'],
            'ar' => ['مستند مطلوب: {{student.names}}', 'مرحبًا {{family.name}}. تحتاج {{school.name}} إلى مستند لـ {{student.names}}: {{document.title}}. الموعد: {{document.due}}. يرجى فتح بوابة ولي الأمر لرفعه.'],
        ],
        'sis_document_rejected' => [
            'en' => ['Please upload again: {{student.names}}', 'Hello {{family.name}}. The document {{document.title}} for {{student.names}} could not be accepted. Reason: {{document.reason}}. Please open the parent portal to upload it again.'],
            'ar' => ['يرجى إعادة الرفع: {{student.names}}', 'مرحبًا {{family.name}}. تعذر قبول المستند {{document.title}} لـ {{student.names}}. السبب: {{document.reason}}. يرجى فتح بوابة ولي الأمر لرفعه مرة أخرى.'],
        ],
        'sis_consent_requested' => [
            'en' => ['Consent needed: {{student.names}}', 'Hello {{family.name}}. {{school.name}} asks for your consent for {{student.names}}: {{consent.title}}. Due: {{consent.due}}. Please open the parent portal to answer.'],
            'ar' => ['موافقة مطلوبة: {{student.names}}', 'مرحبًا {{family.name}}. تطلب {{school.name}} موافقتكم لـ {{student.names}}: {{consent.title}}. الموعد: {{consent.due}}. يرجى فتح بوابة ولي الأمر للرد.'],
        ],
        'sis_letter_issued' => [
            'en' => ['New letter: {{student.names}}', 'Hello {{family.name}}. {{school.name}} has issued a letter for {{student.names}}: {{letter.title}}. Please open the parent portal to see it.'],
            'ar' => ['خطاب جديد: {{student.names}}', 'مرحبًا {{family.name}}. أصدرت {{school.name}} خطابًا لـ {{student.names}}: {{letter.title}}. يرجى فتح بوابة ولي الأمر للاطلاع.'],
        ],
        'sis_letter_request_approved' => [
            'en' => ['Letter request approved: {{student.names}}', 'Hello {{family.name}}. Your request for a {{letter.type}} for {{student.names}} is approved. Please open the parent portal to see it.'],
            'ar' => ['تمت الموافقة على طلب الخطاب: {{student.names}}', 'مرحبًا {{family.name}}. تمت الموافقة على طلبكم {{letter.type_ar}} لـ {{student.names}}. يرجى فتح بوابة ولي الأمر للاطلاع.'],
        ],
        'sis_letter_request_rejected' => [
            'en' => ['Letter request declined: {{student.names}}', 'Hello {{family.name}}. Your request for a {{letter.type}} for {{student.names}} was declined. Reason: {{letter.reason}}. Please open the parent portal to see it.'],
            'ar' => ['تم رفض طلب الخطاب: {{student.names}}', 'مرحبًا {{family.name}}. تم رفض طلبكم {{letter.type_ar}} لـ {{student.names}}. السبب: {{letter.reason}}. يرجى فتح بوابة ولي الأمر للاطلاع.'],
        ],
        'sis_letter_request_issued' => [
            'en' => ['Letter ready: {{student.names}}', 'Hello {{family.name}}. The {{letter.type}} for {{student.names}} is ready to download. Please open the parent portal to see it.'],
            'ar' => ['الخطاب جاهز: {{student.names}}', 'مرحبًا {{family.name}}. {{letter.type_ar}} لـ {{student.names}} جاهز للتنزيل. يرجى فتح بوابة ولي الأمر للاطلاع.'],
        ],
        'sis_incident_parent' => [
            'en' => ['A note about {{student.names}}', 'Hello {{family.name}}. {{school.name}} recorded an incident ({{incident.type}}) for {{student.names}} on {{incident.date}}. Please open the parent portal or contact the school.'],
            'ar' => ['ملاحظة بخصوص {{student.names}}', 'مرحبًا {{family.name}}. سجلت {{school.name}} حادثة ({{incident.type_ar}}) لـ {{student.names}} بتاريخ {{incident.date}}. يرجى فتح بوابة ولي الأمر أو التواصل مع المدرسة.'],
        ],
        'sis_behaviour_family' => [
            'en' => ['Behaviour note: {{student.names}}', 'Hello {{family.name}}. {{school.name}} recorded a behaviour note ({{behaviour.kind}}) for {{student.names}} on {{behaviour.date}}. Please open the parent portal to see it.'],
            'ar' => ['ملاحظة سلوكية: {{student.names}}', 'مرحبًا {{family.name}}. سجلت {{school.name}} ملاحظة سلوكية ({{behaviour.kind_ar}}) لـ {{student.names}} بتاريخ {{behaviour.date}}. يرجى فتح بوابة ولي الأمر للاطلاع.'],
        ],
        'sis_conference_booked' => [
            'en' => ['Conference booked: {{student.names}}', 'Hello {{family.name}}. Your {{conference.title}} meeting for {{student.names}} is booked for {{conference.when}} with {{conference.teacher}}. Please open the parent portal to see it.'],
            'ar' => ['تم حجز الاجتماع: {{student.names}}', 'مرحبًا {{family.name}}. تم حجز اجتماع {{conference.title}} لـ {{student.names}} في {{conference.when}} مع {{conference.teacher}}. يرجى فتح بوابة ولي الأمر للاطلاع.'],
        ],
        'sis_conference_cancelled' => [
            'en' => ['Conference cancelled: {{student.names}}', 'Hello {{family.name}}. The {{conference.title}} meeting for {{student.names}} on {{conference.when}} was cancelled. Reason: {{conference.reason}}. Please open the parent portal to see it.'],
            'ar' => ['تم إلغاء الاجتماع: {{student.names}}', 'مرحبًا {{family.name}}. تم إلغاء اجتماع {{conference.title}} لـ {{student.names}} في {{conference.when}}. السبب: {{conference.reason}}. يرجى فتح بوابة ولي الأمر للاطلاع.'],
        ],
        'sis_conference_changed' => [
            'en' => ['Conference moved: {{student.names}}', 'Hello {{family.name}}. The {{conference.title}} meeting for {{student.names}} has a new date: {{conference.when}}, with {{conference.teacher}}. Please open the parent portal to see it.'],
            'ar' => ['تغير موعد الاجتماع: {{student.names}}', 'مرحبًا {{family.name}}. تغير موعد اجتماع {{conference.title}} لـ {{student.names}} إلى {{conference.when}} مع {{conference.teacher}}. يرجى فتح بوابة ولي الأمر للاطلاع.'],
        ],
    ];

    /** Whole-school, campus or grade audiences, and paid channels, need sis_notices.send_wide. */
    public static function isWide(Notice $notice): bool
    {
        return in_array($notice->audience_type, self::WIDE_AUDIENCES, true)
            || array_intersect($notice->channels ?? [], self::PAID_CHANNELS) !== [];
    }

    /** Without send_wide, a section, class group or student audience must be the sender's own. */
    private static function assertOwnAudience(array $data, User $by): void
    {
        if ($by->can('sis_notices.send_wide')) {
            return;
        }

        $today = Carbon::today()->toDateString();
        $assigned = fn (string $column) => StaffAssignment::where('user_id', $by->id)->onDate($today)->whereNotNull($column)
            ->pluck($column)->map(fn ($v) => (int) $v)->all();
        $own = match ($data['audience_type']) {
            'section' => $assigned('section_id'),
            'class_group' => $assigned('class_group_id'),
            'students' => SisPolicy::visibleStudentIds($by),
            default => null,
        };

        if ($own !== null && array_diff(array_map('intval', $data['audience_ids'] ?? []), $own) !== []) {
            throw new SisRuleException(__('sis_notices.error_audience_not_yours'));
        }
    }

    /** Notices wait for a second person to approve when this school setting is on. */
    public static function requiresApproval(): bool
    {
        return (bool) Tenant::school()?->setting('sis.notices.require_approval', false);
    }

    /**
     * Saves a notice. save_as = draft keeps it; send sends it now, at scheduled_for, or waits for approval.
     *
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $by): Notice
    {
        Sis::assertEnabled();
        $save = $data['save_as'] ?? 'draft';
        self::assertOwnAudience($data, $by);

        $notice = Notice::create([
            'title' => mb_substr((string) $data['title'], 0, 120),
            'body_en' => (string) $data['body_en'],
            'body_ar' => ! empty($data['body_ar']) ? $data['body_ar'] : null,
            'audience_type' => $data['audience_type'],
            'audience_ids' => $data['audience_ids'] ?? [],
            'recipients' => array_values(array_intersect(Notice::RECIPIENTS, $data['recipients'] ?? ['guardians'])),
            'channels' => array_values(array_intersect(Notice::CHANNELS, $data['channels'] ?? ['portal'])),
            'status' => 'draft',
            'scheduled_for' => $data['scheduled_for'] ?? null,
            'created_by' => $by->id,
            'is_demo' => false,
        ]);

        if ($save !== 'send') {
            return $notice;
        }
        if (! $by->can('sis_notices.send')) {
            throw new NoAccess('sis_notices.send');
        }

        if (self::requiresApproval() || (self::isWide($notice) && ! $by->can('sis_notices.send_wide'))) {
            $notice->update(['status' => 'pending_approval']);
            SisAudit::record('notice.held', $notice, ['status' => 'draft'], ['status' => 'pending_approval'], 'ui', $by);

            return $notice->refresh();
        }

        return self::dispatch($notice);
    }

    /** A second person with send rights approves a notice that is waiting. The author cannot approve their own. */
    public static function approve(Notice $notice, User $by): Notice
    {
        Sis::assertEnabled();
        if (! $by->can(self::isWide($notice) ? 'sis_notices.send_wide' : 'sis_notices.send') || $notice->created_by === $by->id) {
            throw new NoAccess('sis_notices.send');
        }
        if ($notice->status !== 'pending_approval') {
            throw new SisRuleException(__('sis_notices.error_not_waiting'));
        }

        $notice->forceFill(['approved_by' => $by->id, 'approved_at' => now()])->save();
        SisAudit::record('notice.approve', $notice, ['status' => 'pending_approval'], ['status' => 'approved'], 'ui', $by);

        return self::dispatch($notice);
    }

    /** Sends now, or schedules it when the time is in the future. */
    private static function dispatch(Notice $notice): Notice
    {
        if ($notice->scheduled_for && $notice->scheduled_for->isFuture()) {
            $notice->update(['status' => 'scheduled']);

            return $notice->refresh();
        }

        $notice->update(['status' => 'queued']);
        SisAudit::record('notice.queue', $notice, null, ['status' => 'queued'], 'ui');
        SendNotice::dispatch(Tenant::id(), $notice->id);

        return $notice->refresh();
    }

    /** Sends every scheduled notice whose time has come. Used by the scheduled command. */
    public static function sendDue(): int
    {
        $count = 0;
        Notice::where('status', 'scheduled')->where('scheduled_for', '<=', now())->get()->each(function (Notice $notice) use (&$count) {
            self::send($notice);
            $count++;
        });

        // Resume anything a failed job or request left behind. Delivery dedupe keys stop a second send.
        Notice::whereIn('status', ['queued', 'sending'])->where('updated_at', '<=', now()->subMinutes(30))->get()
            ->each(function (Notice $notice) use (&$count) {
                self::send($notice);
                $count++;
            });

        return $count;
    }

    /** Writes the deliveries for a notice. Returns how many messages and portal items were logged. */
    public static function send(Notice $notice): int
    {
        $notice->update(['status' => 'sending']);
        $students = self::studentIds($notice->audience_type, $notice->audience_ids ?? []);
        $logged = 0;

        if (in_array('students', $notice->recipients ?? [], true)) {
            foreach ($students as $studentId) {
                self::portalItem($notice, 'notice', null, $studentId, 'notice:'.$notice->id.':portal:student:'.$studentId);
                $logged++;
            }
        }

        if (in_array('guardians', $notice->recipients ?? [], true)) {
            $pairs = self::guardiansFor($students);
            if (in_array('portal', $notice->channels ?? [], true)) {
                foreach ($pairs as [$guardian, $studentId]) {
                    self::portalItem($notice, 'notice', $guardian, $studentId, 'notice:'.$notice->id.':portal:'.$guardian->id.':'.$studentId);
                    $logged++;
                }
            }
            foreach ($pairs->unique(fn ($row) => $row[0]->id) as [$guardian]) {
                foreach (array_intersect(['email', 'sms', 'whatsapp'], $notice->channels ?? []) as $channel) {
                    $subject = $notice->title;
                    $body = trim($notice->body_en.($notice->body_ar ? "\n\n".$notice->body_ar : ''));
                    self::deliver('notice', $channel, $guardian, null, null, $subject, $body, 'notice:'.$notice->id.':'.$channel.':'.$guardian->id, $notice->id);
                    $logged++;
                }
            }
        }

        if (in_array('staff', $notice->recipients ?? [], true) && in_array('email', $notice->channels ?? [], true)) {
            foreach (self::staffFor($notice->audience_type, $notice->audience_ids ?? []) as $user) {
                self::deliver('notice', 'email', null, null, $user, $notice->title, $notice->body_en, 'notice:'.$notice->id.':email:user:'.$user->id, $notice->id);
                $logged++;
            }
        }

        $notice->update(['status' => 'sent', 'sent_at' => now()]);
        SisAudit::record('notice.send', $notice, null, ['deliveries' => $logged], 'job');

        return $logged;
    }

    /**
     * Student ids in an audience today. School and campus audiences use active enrollments, grade the same,
     * section and class group use today's placements.
     *
     * @param  list<int>  $ids
     * @return Collection<int, int>
     */
    public static function studentIds(string $type, array $ids): Collection
    {
        $today = Carbon::now(AttendanceSchemes::timezone())->toDateString();

        $query = match ($type) {
            'campus' => Enrollment::where('status', 'active')->whereIn('campus_id', $ids)->pluck('student_id'),
            'grade' => Enrollment::where('status', 'active')->whereIn('grade_id', $ids)->pluck('student_id'),
            'section' => SectionPlacement::onDate($today)->whereIn('section_id', $ids)->pluck('student_id'),
            'class_group' => ClassGroupMember::onDate($today)->whereIn('class_group_id', $ids)->pluck('student_id'),
            'students' => collect($ids),
            default => Enrollment::where('status', 'active')->pluck('student_id'),
        };

        return collect($query)->map(fn ($id) => (int) $id)->unique()->values();
    }

    /**
     * Guardians who should hear about these students, with the student they relate to. A guardian gets
     * a child only through receives_reports, can_view and not restricted. A child with no link rows falls
     * back to the family's guardians.
     *
     * @return Collection<int, array{0: Guardian, 1: int}>
     */
    public static function guardiansFor(Collection $studentIds): Collection
    {
        $out = collect();
        foreach (Student::with('family')->whereIn('id', $studentIds)->get() as $student) {
            $links = StudentGuardian::where('student_id', $student->id);
            if ((clone $links)->exists()) {
                $rows = (clone $links)->with('guardian')->where('receives_reports', true)->where('can_view', true)->where('restricted', false)->get();
                foreach ($rows as $row) {
                    if ($row->guardian) {
                        $out->push([$row->guardian, $student->id]);
                    }
                }
            } else {
                foreach (Guardian::where('family_id', $student->family_id)->get() as $guardian) {
                    $out->push([$guardian, $student->id]);
                }
            }
        }

        return $out;
    }

    /** Staff to email: teachers assigned to the audience today, or everyone assigned in the school. */
    private static function staffFor(string $type, array $ids): Collection
    {
        $today = Carbon::now(AttendanceSchemes::timezone())->toDateString();
        $query = StaffAssignment::onDate($today);
        if ($type === 'section') {
            $query->whereIn('section_id', $ids);
        } elseif ($type === 'class_group') {
            $query->whereIn('class_group_id', $ids);
        }

        return User::whereIn('id', $query->pluck('user_id')->unique())->get();
    }

    /** A portal item: a row only, shown on the portal. Read receipts come from read_at. */
    private static function portalItem(?Notice $notice, string $kind, ?Guardian $guardian, ?int $studentId, string $dedupe): NoticeDelivery
    {
        return NoticeDelivery::firstOrCreate(
            ['school_id' => Tenant::id(), 'dedupe_key' => $dedupe],
            [
                'notice_id' => $notice?->id, 'kind' => $kind, 'guardian_id' => $guardian?->id, 'student_id' => $studentId,
                'channel' => 'portal', 'status' => 'portal',
            ]
        );
    }

    /**
     * Sends one message to a guardian or staff member on one channel, unless it was sent before (dedupe key),
     * the contact opted out, or there is no address. Always logs the outcome.
     */
    public static function deliver(string $kind, string $channel, ?Guardian $guardian, ?int $studentId, ?User $user, string $subject, string $body, string $dedupe, ?int $noticeId = null, ?string $to = null): NoticeDelivery
    {
        $existing = NoticeDelivery::where('school_id', Tenant::id())->where('dedupe_key', $dedupe)->first();
        if ($existing) {
            return $existing;
        }

        $to ??= self::addressFor($channel, $guardian, $user);
        $base = [
            'school_id' => Tenant::id(), 'notice_id' => $noticeId, 'kind' => $kind, 'guardian_id' => $guardian?->id,
            'student_id' => $studentId, 'user_id' => $user?->id, 'channel' => $channel, 'dedupe_key' => $dedupe,
        ];

        if ($to === null) {
            return NoticeDelivery::create($base + ['status' => 'skipped_no_contact']);
        }
        if (self::optedOut($to, $channel)) {
            return NoticeDelivery::create($base + ['status' => 'skipped_opt_out']);
        }

        try {
            $message = Messaging::send($channel, null, $to, $subject, $body, $dedupe, $user?->id, purpose: Messaging::TRANSACTIONAL);
            [$status, $error] = match ($message?->status) {
                'Not configured' => ['not_configured', 'not_configured'],
                'Failed' => ['failed', $message->error],
                'Skipped' => ['skipped_opt_out', null],
                default => ['sent', null],
            };

            return NoticeDelivery::create($base + [
                'status' => $status,
                'provider_id' => $message?->provider_message_id,
                // A code, so the screen can show it in the reader's language.
                'error' => $error === null ? null : ($error === 'not_configured' ? $error : 'provider_refused'),
            ]);
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('sis.notice.send_failed', ['error' => $e->getMessage()]);

            return NoticeDelivery::create($base + ['status' => 'failed', 'error' => 'send_failed']);
        }
    }

    /** The address for a channel: phone for SMS and WhatsApp, email for email. Null when there is none. */
    public static function addressFor(string $channel, ?Guardian $guardian, ?User $user): ?string
    {
        if ($user) {
            return $channel === 'email' ? $user->email : null;
        }
        $family = $guardian?->family ?? Family::find($guardian?->family_id);
        if (! $guardian || ! $family) {
            return null;
        }

        return match ($channel) {
            'sms', 'whatsapp' => $family->primary_phone ?: null,
            'email' => $guardian->email ?: ($family->primary_email ?: null),
            default => null,
        };
    }

    /** Does the contact ask not to be messaged on this channel? */
    public static function optedOut(string $contact, string $channel): bool
    {
        return Messaging::optedOut($contact, $channel);
    }

    /** The channel a family's absence alert goes by: their choice, else WhatsApp with a phone, else email. */
    public static function alertChannel(Family $family): string
    {
        return AppointmentReminders::channelFor($family);
    }

    /** Makes sure the family message templates exist in EN and AR for this school. */
    public static function ensureFamilyTemplates(): void
    {
        $now = now();
        foreach (self::FAMILY_TEMPLATES as $key => $languages) {
            foreach ($languages as $language => [$subject, $body]) {
                DB::table('message_templates')->insertOrIgnore([
                    'school_id' => Tenant::id(), 'key' => $key, 'language' => $language,
                    'subject' => $subject, 'body' => $body, 'wa_status' => 'Not submitted',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    /** A translated label in both languages, to merge into template values. */
    public static function label(string $field, string $langKey, array $replace = []): array
    {
        return [$field => __($langKey, $replace, 'en'), $field.'_ar' => __($langKey, $replace, 'ar')];
    }

    /** Sends one templated message to a guardian on their preferred channel. */
    public static function messageGuardian(Guardian $guardian, ?int $studentId, string $kind, string $templateKey, array $values, string $dedupe): NoticeDelivery
    {
        $family = $guardian->family;
        $channel = $family ? self::alertChannel($family) : 'email';
        if (self::addressFor($channel, $guardian, null) === null) {
            $channel = 'email';
        }
        self::ensureFamilyTemplates();
        $message = MessageTemplates::render($templateKey, $values + [
            'school.name' => Tenant::school()->name, 'family.name' => $family?->name ?? $guardian->name,
        ], ['en', 'ar']);

        return self::deliver($kind, $channel, $guardian, $studentId, null, $message['subject'], $message['body'], $dedupe);
    }

    /** One message per guardian about their children among these students. Returns how many were sent. */
    public static function messageStudentsFamilies(string $kind, string $templateKey, iterable $studentIds, array $values, string $dedupePrefix): int
    {
        $pairs = self::guardiansFor(collect($studentIds)->map(fn ($id) => (int) $id));
        $sent = 0;
        foreach ($pairs->groupBy(fn ($row) => $row[0]->id) as $guardianId => $rows) {
            $ids = $rows->map(fn ($row) => $row[1])->unique()->values();
            $names = Student::whereIn('id', $ids)->get()->map->fullName()->implode(', ');
            $delivery = self::messageGuardian(
                $rows->first()[0], $ids->count() === 1 ? $ids->first() : null, $kind, $templateKey,
                ['student.names' => $names] + $values, "{$dedupePrefix}:guardian:{$guardianId}"
            );
            if ($delivery->status === 'sent') {
                $sent++;
            }
        }

        return $sent;
    }

    /** Makes sure the absence and late alert templates exist in EN and AR (the shared defaults are not changed). */
    public static function ensureAlertTemplates(): void
    {
        $now = now();
        $rows = [
            'sis_absence' => [
                'en' => ['Absence: {{student.names}}', 'Hello {{family.name}}. Attendance for {{student.names}} at {{school.name}} on {{absence.date}}: absent. If this is not right, or you want to tell us why, reply to this message or use the parent portal.'],
                'ar' => ['غياب: {{student.names}}', 'مرحبًا {{family.name}}. الحضور لـ {{student.names}} في {{school.name}} بتاريخ {{absence.date}}: غائب. إذا لم يكن ذلك صحيحًا أو أردتم إبلاغنا بالسبب، يرجى الرد على هذه الرسالة أو استخدام بوابة ولي الأمر.'],
            ],
            'sis_late' => [
                'en' => ['Late arrival: {{student.names}}', 'Hello {{family.name}}. Attendance for {{student.names}} at {{school.name}} on {{absence.date}}: late arrival. If you want to tell us why, reply to this message or use the parent portal.'],
                'ar' => ['تأخر: {{student.names}}', 'مرحبًا {{family.name}}. الحضور لـ {{student.names}} في {{school.name}} بتاريخ {{absence.date}}: تأخر. إن أردتم إبلاغنا بالسبب، يرجى الرد على هذه الرسالة أو استخدام بوابة ولي الأمر.'],
            ],
        ];
        foreach ($rows as $key => $languages) {
            foreach ($languages as $language => [$subject, $body]) {
                DB::table('message_templates')->insertOrIgnore([
                    'school_id' => Tenant::id(), 'key' => $key, 'language' => $language,
                    'subject' => $subject, 'body' => $body, 'wa_status' => 'Not submitted',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
}
