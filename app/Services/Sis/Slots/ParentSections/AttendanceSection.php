<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Sis\AbsenceRequest;
use App\Models\Sis\AttendanceMark;
use App\Models\Student;
use App\Services\Sis\AttendanceStats;
use App\Services\Sis\AttendanceSchemes;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\SisPolicy;
use Illuminate\Support\Carbon;

/** Parent child page section: today's status, this term's attendance, and the absence request form. */
class AttendanceSection implements Slot
{
    public function key(): string
    {
        return 'attendance';
    }

    public function order(): int
    {
        return 20;
    }

    public function label(): string
    {
        return 'sis_attendance.tab';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof Guardian && $subject instanceof Student && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $today = Carbon::now(AttendanceSchemes::timezone())->startOfDay();
        $todayMark = AttendanceMark::with(['code:id,category,label_en', 'register:id,date,status,submitted_at'])
            ->where('student_id', $subject->id)
            ->whereHas('register', fn ($q) => $q->whereDate('date', $today->toDateString())->where('status', 'submitted'))
            ->orderByDesc('id')->first();
        $stats = AttendanceStats::forStudent($subject, $today->copy()->subDays(89), $today);

        return [
            'today' => $todayMark ? [
                'category' => $todayMark->code?->category,
                'label' => $todayMark->code?->label_en,
                'reason' => $todayMark->reason,
                'submittedAt' => $todayMark->register->submitted_at?->format('H:i'),
            ] : ['category' => null, 'label' => null, 'reason' => null, 'submittedAt' => null],
            'presentPct' => $stats['present_pct'],
            'requests' => AbsenceRequest::where('student_id', $subject->id)->orderByDesc('id')->limit(10)->get()
                ->map(fn (AbsenceRequest $r) => [
                    'id' => $r->id, 'from' => $r->date_from->toDateString(), 'to' => $r->date_to->toDateString(),
                    'reason' => $r->reason, 'status' => $r->status, 'decisionNote' => $r->decision_note,
                ])->values(),
            'reasons' => collect(AbsenceRequest::REASONS)->map(fn ($r) => ['key' => $r])->values(),
            'today_date' => $today->toDateString(),
            'postPath' => '/children/'.$subject->id.'/absence-requests',
        ];
    }
}
