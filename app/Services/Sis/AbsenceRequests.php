<?php

namespace App\Services\Sis;

use App\Exceptions\NoAccess;
use App\Models\Guardian;
use App\Models\Sis\AbsenceRequest;
use App\Models\Sis\AttendanceCode;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Guardian absence requests. A guardian asks; staff decide. An approved request sets the excused code on
 * open registers it covers, and every later register for those dates starts with it (Attendance::seedMarks).
 */
class AbsenceRequests
{
    /** A guardian asks for a child to be away. Needs can_view on that child. Staff see it in the queue. */
    public static function request(Guardian $guardian, Student $student, array $data): AbsenceRequest
    {
        Sis::assertEnabled();

        if (! SisPolicy::canSeeStudent($guardian, $student)) {
            throw new NoAccess('guardian.view');
        }

        $from = Carbon::parse($data['date_from'])->startOfDay();
        $to = Carbon::parse($data['date_to'] ?? $data['date_from'])->startOfDay();
        if ($to->lessThan($from)) {
            throw new SisRuleException(__('sis_attendance.error_dates_order'));
        }
        if ($from->diffInDays($to) > 60) {
            throw new SisRuleException(__('sis_attendance.error_dates_too_long'));
        }

        return AbsenceRequest::create([
            'student_id' => $student->id,
            'guardian_id' => $guardian->id,
            'date_from' => $from->toDateString(),
            'date_to' => $to->toDateString(),
            'sessions' => in_array($data['sessions'] ?? 'all', AbsenceRequest::SESSIONS, true) ? $data['sessions'] : 'all',
            'reason' => in_array($data['reason'] ?? 'other', AbsenceRequest::REASONS, true) ? $data['reason'] : 'other',
            'note' => isset($data['note']) ? mb_substr((string) $data['note'], 0, 500) : null,
            'attachment_path' => $data['attachment_path'] ?? null,
            'status' => 'pending',
        ]);
    }

    /** Approve or reject. Approving pre-fills open registers the request covers with the excused code. */
    public static function decide(AbsenceRequest $absence, string $decision, ?string $note, User $by): AbsenceRequest
    {
        Sis::assertEnabled();
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new SisRuleException(__('sis_attendance.error_decision'));
        }

        $before = ['status' => $absence->status];
        $absence->forceFill([
            'status' => $decision, 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note,
        ])->save();

        if ($decision === 'approved') {
            self::prefillOpenRegisters($absence);
        }

        SisAudit::record('absence_request.'.$decision, $absence, $before, ['status' => $decision], 'ui', $by);

        return $absence->refresh();
    }

    /** Open registers in the range get the excused code on students still Present. Submitted ones are never changed. */
    private static function prefillOpenRegisters(AbsenceRequest $absence): void
    {
        $excused = AttendanceCode::where('category', 'excused')->orderBy('sort')->first();
        if (! $excused) {
            return;
        }

        $registers = AttendanceRegister::where('status', 'open')
            ->whereDate('date', '>=', $absence->date_from)->whereDate('date', '<=', $absence->date_to)
            ->when($absence->sessions !== 'all', fn ($q) => $q->where('session', $absence->sessions))
            ->get();

        foreach ($registers as $register) {
            AttendanceMark::where('register_id', $register->id)->where('student_id', $absence->student_id)
                ->whereHas('code', fn ($q) => $q->where('category', 'present'))
                ->update(['code_id' => $excused->id, 'reason' => $absence->reason]);
        }
    }
}
