<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Deposit;
use App\Models\Grade;
use App\Models\ReenrolmentCycle;
use App\Models\ReenrolmentRecord;
use App\Models\Sis\Enrollment;
use App\Models\Student;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Re-enrolment for the next academic year. One record per student per cycle.
 * A parent confirms once; later attempts are refused so the deposit is never counted twice.
 */
class Reenrolment
{
    /**
     * Each current student's grade for re-enrolment into $cycleYear. SIS enrolments win over applications.
     * Applicants, and students joining in the cycle year, are not included.
     *
     * @return array<int, int> student id => grade id
     */
    public static function currentGrades(int $cycleYear): array
    {
        $out = [];
        foreach (Application::where('stage', 'Enrolled')->where('academic_year', '<', $cycleYear)->orderBy('academic_year')->get(['student_id', 'grade_id']) as $a) {
            $out[$a->student_id] = $a->grade_id;
        }
        foreach (Enrollment::where('status', 'active')->orderBy('starts_on')->get(['student_id', 'grade_id']) as $e) {
            $out[$e->student_id] = $e->grade_id;
        }

        return $out;
    }

    /** Every grade except the last one, which is the leaving grade. */
    public static function defaultGradeIds(): array
    {
        return Grade::orderBy('sort_order')->orderBy('id')->pluck('id')->slice(0, -1)->values()->all();
    }

    /** Opens or reopens the window. Records are only ever added. Null grades means every grade. */
    public static function openCycle(int $year, ?string $opensOn, ?string $closesOn, int $depositMinor, ?array $gradeIds = null): ReenrolmentCycle
    {
        return DB::transaction(function () use ($year, $opensOn, $closesOn, $depositMinor, $gradeIds) {
            $gradeIds = $gradeIds === null ? null : array_map('intval', array_values($gradeIds));
            $cycle = ReenrolmentCycle::updateOrCreate(
                ['academic_year' => $year],
                ['opens_on' => $opensOn, 'closes_on' => $closesOn, 'deposit_minor' => $depositMinor, 'status' => 'Open',
                    'grade_ids' => $gradeIds, 'closed_at' => null, 'closed_by' => null],
            );

            $current = self::currentGrades($year);
            if ($gradeIds !== null) {
                $current = array_filter($current, fn ($grade) => in_array((int) $grade, $gradeIds, true));
            }
            $families = Student::whereIn('id', array_keys($current))->pluck('family_id', 'id');
            foreach ($families as $studentId => $familyId) {
                ReenrolmentRecord::firstOrCreate(
                    ['cycle_id' => $cycle->id, 'student_id' => $studentId],
                    ['school_id' => Tenant::id(), 'family_id' => $familyId],
                );
            }

            return $cycle;
        });
    }

    /** Sends the invitation in the family's language. Idempotent per record. Returns false when nothing was sent. */
    public static function send(ReenrolmentRecord $record, int $userId): bool
    {
        if ($record->status !== 'Not sent' || ! self::message($record, 'reenrolment.invite', 'reenrol:'.$record->id, $userId)) {
            return false;
        }
        $from = $record->status;
        $record->update(['status' => 'Sent', 'sent_at' => now()]);
        StatusChanges::record($record, $from, 'Sent', 'staff', $userId);
        Activities::log($record->student, 'system', 'Re-enrolment invitation sent.', $userId);

        return true;
    }

    /** Reminds families that were invited and have not answered, at most once a day. */
    public static function remind(ReenrolmentCycle $cycle, int $userId): int
    {
        if (! $cycle->acceptsAnswers()) {
            return 0;
        }
        $now = now(Tenant::school()->timezone);
        $count = 0;
        foreach ($cycle->records()->where('status', 'Sent')->get() as $record) {
            if ($record->last_reminded_at && $record->last_reminded_at->gte($now->copy()->startOfDay())) {
                continue;
            }
            if (self::message($record, 'reenrolment.reminder', 'reenrol-remind:'.$record->id.':'.$now->toDateString(), $userId)) {
                $record->update(['last_reminded_at' => now()]);
                $count++;
            }
        }

        return $count;
    }

    private static function message(ReenrolmentRecord $record, string $template, string $key, int $userId): bool
    {
        $record->loadMissing(['student', 'family', 'cycle']);
        $family = $record->family;
        $language = MessageTemplates::languageOf($family);
        $channel = MessageTemplates::channelFor($template, AppointmentReminders::channelFor($family), $family);
        $to = $channel === 'email' ? $family->primary_email : $family->primary_phone;
        if (! $to && $family->primary_email) {
            [$channel, $to] = ['email', $family->primary_email];
        }
        if (! $to) {
            return false;
        }

        $school = Tenant::school();
        $m = MessageTemplates::render($template, [
            'family.name' => $family->name,
            'student.name' => $record->student->fullName(),
            'school.name' => $school->name,
            'reenrolment.year' => \App\Support\YearLabel::format($record->cycle->academic_year, $school, $language === 'ar'),
            'reenrolment.deposit' => Money::format((int) $record->cycle->deposit_minor, $school->currency),
            'reenrolment.closes_on' => $record->cycle->closes_on?->format('d M Y') ?? '—',
        ], [$language]);
        Messaging::send($channel, $record->student, $to, $m['subject'], $m['body'], $key, $userId, purpose: Messaging::BULK);

        return true;
    }

    public static function close(ReenrolmentCycle $cycle, int $userId): void
    {
        $from = $cycle->status;
        $cycle->update(['status' => 'Closed', 'closed_at' => now(), 'closed_by' => $userId]);
        Activities::log($cycle, 'system', 'Re-enrolment window '.$from.' → Closed', $userId);
    }

    public static function reopen(ReenrolmentCycle $cycle, ?string $closesOn, int $userId): void
    {
        $from = $cycle->status;
        $cycle->update(['status' => 'Open', 'closed_at' => null, 'closed_by' => null] + ($closesOn ? ['closes_on' => $closesOn] : []));
        Activities::log($cycle, 'system', 'Re-enrolment window '.$from.' → Open', $userId);
    }

    public static function confirm(ReenrolmentRecord $record, bool $needsTransport, ?string $note, ?int $guardianId = null, ?int $byUserId = null): ReenrolmentRecord
    {
        return self::respond($record, function (ReenrolmentRecord $r) use ($needsTransport, $note, $byUserId) {
            $r->update([
                'status' => 'Confirmed', 'needs_transport' => $needsTransport, 'note' => $note, 'answered_by' => $byUserId,
                'deposit_minor' => (int) ($r->cycle->deposit_minor ?? 0),
            ]);
            self::invoiceDeposit($r, $byUserId);
        }, $byUserId, $guardianId);
    }

    public static function notReturning(ReenrolmentRecord $record, string $reason, ?int $guardianId = null, ?int $byUserId = null): ReenrolmentRecord
    {
        return self::respond($record, fn (ReenrolmentRecord $r) => $r->update([
            'status' => 'Not returning', 'reason' => mb_substr($reason, 0, 300), 'answered_by' => $byUserId,
        ]), $byUserId, $guardianId);
    }

    /** One deposit invoice per record: the record lock, the invoice id and the source key each stop a second one. */
    private static function invoiceDeposit(ReenrolmentRecord $r, ?int $byUserId): void
    {
        $cycle = $r->cycle;
        if ($cycle->deposit_minor <= 0 || $r->invoice_id) {
            return;
        }
        $school = Tenant::school();
        $invoice = InvoiceBuilder::issue([
            'student' => $r->student,
            'kind' => \App\Models\Invoice::KIND_REENROLMENT,
            'academic_year' => $cycle->academic_year,
            'extra_lines' => [['description' => trans('invoices.kinds.reenrolment', [], $school->default_locale ?: 'en').' '.\App\Support\YearLabel::format($cycle->academic_year, $school, $school->default_locale === 'ar'),
                'amount_minor' => (int) $cycle->deposit_minor, 'taxable' => true]],
            'due_on' => $cycle->closes_on?->toDateString(),
        ], $byUserId, 'reenrol:'.$r->id);
        Deposit::create([
            'application_id' => null, 'student_id' => $r->student_id, 'academic_year' => $cycle->academic_year, 'invoice_id' => $invoice->id,
            'amount_minor' => (int) $cycle->deposit_minor, 'refundable' => false, 'status' => 'Invoiced',
        ]);
        $r->update(['invoice_id' => $invoice->id]);
    }

    private static function respond(ReenrolmentRecord $record, callable $change, ?int $byUserId, ?int $guardianId): ReenrolmentRecord
    {
        return DB::transaction(function () use ($record, $change, $byUserId, $guardianId) {
            $locked = ReenrolmentRecord::lockForUpdate()->findOrFail($record->id);
            $locked->load('cycle');
            if (in_array($locked->status, ['Confirmed', 'Not returning'], true)) {
                abort(409, __('reenrolment.already_answered'));
            }
            // Staff may record an answer that arrives after the window; parents may not.
            if (! $byUserId) {
                abort_unless($locked->cycle->acceptsAnswers(), 422, __('reenrolment.window_closed'));
            }
            $from = $locked->status;
            $change($locked);
            $locked->update(['responded_at' => now()]);
            StatusChanges::record($locked, $from, $locked->status, $byUserId ? 'staff' : 'parent', $byUserId ?? $guardianId, $locked->reason);
            Activities::log($locked->student, 'system', 'Re-enrolment answer: '.$locked->fresh()->status.'.', $byUserId);

            return $locked->fresh();
        });
    }
}
