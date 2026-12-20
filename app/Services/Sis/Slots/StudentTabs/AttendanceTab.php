<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Sis\AttendanceMark;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\AttendanceStats;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\SisPolicy;
use Illuminate\Support\Carbon;

/** Student profile tab: calendar strip, totals for the term, and recent marks with their history. */
class AttendanceTab implements Slot
{
    public function key(): string
    {
        return 'attendance';
    }

    public function order(): int
    {
        return 30;
    }

    public function label(): string
    {
        return 'sis_attendance.tab';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student
            && $viewer->can('sis_attendance.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $to = Carbon::today();
        $from = $to->copy()->subDays(89);
        $stats = AttendanceStats::forStudent($subject, $from, $to);

        $recent = AttendanceMark::with(['code:id,code,label_en', 'register:id,date,session,section_id,class_group_id', 'changes.oldCode:id,code', 'changes.newCode:id,code', 'changes.user:id,name'])
            ->where('student_id', $subject->id)
            ->whereHas('register', fn ($q) => $q->where('status', 'submitted'))
            ->orderByDesc('id')->limit(15)->get();

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'presentPct' => $stats['present_pct'],
            'totals' => ['present' => $stats['present'], 'absent' => $stats['absent'], 'late' => $stats['late'], 'excused' => $stats['excused'], 'marks' => $stats['total']],
            'calendar' => collect($stats['calendar'])->map(fn ($category, $date) => ['date' => $date, 'category' => $category])->values(),
            'recent' => $recent->map(fn (AttendanceMark $m) => [
                'id' => $m->id,
                'date' => $m->register->date->toDateString(),
                'session' => $m->register->session,
                'code' => $m->code?->code,
                'label' => $m->code?->label_en,
                'reason' => $m->reason,
                'history' => $m->changes->map(fn ($c) => [
                    'from' => $c->oldCode?->code, 'to' => $c->newCode?->code, 'reason' => $c->reason,
                    'by' => $c->user?->name, 'at' => $c->created_at?->format('d M Y H:i'),
                ])->values(),
            ])->values(),
        ];
    }
}
