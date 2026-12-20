<?php

namespace App\Services\Sis\Slots\HomeWidgets;

use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\StaffAssignment;
use App\Models\User;
use App\Services\Sis\AttendanceSchemes;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\Sis;
use Illuminate\Support\Carbon;

/**
 * Home widget. Teachers see the registers they have not taken today. Staff who can view all attendance
 * see overdue registers counted by section.
 */
class RegistersDueWidget implements Slot
{
    public function key(): string
    {
        return 'registers_due';
    }

    public function order(): int
    {
        return 20;
    }

    public function label(): string
    {
        return 'sis_attendance.widget_title';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && Sis::enabled() && $viewer->can('sis_attendance.view')
            && ($viewer->can('sis_attendance.take') || $viewer->can('sis_attendance.view_all'));
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $today = now(AttendanceSchemes::timezone())->toDateString();

        if ($viewer->can('sis_attendance.view_all')) {
            $overdue = AttendanceRegister::with('section:id,name', 'classGroup:id,name')
                ->where('status', 'open')->whereNotNull('overdue_flagged_at')->whereDate('date', '<=', $today)->get();

            return [
                'mode' => 'overdue',
                'overdueCount' => $overdue->count(),
                'bySection' => $overdue->groupBy(fn (AttendanceRegister $r) => $r->section?->name ?? $r->classGroup?->name ?? '—')
                    ->map->count()->sortDesc()->map(fn ($n, $name) => ['name' => $name, 'count' => $n])->values(),
                'link' => '/attendance',
            ];
        }

        $assigned = StaffAssignment::where('user_id', $viewer->id)->onDate($today)->get();
        $taken = AttendanceRegister::where('date', $today)
            ->where(fn ($q) => $q->whereIn('section_id', $assigned->pluck('section_id')->filter())
                ->orWhereIn('class_group_id', $assigned->pluck('class_group_id')->filter()))
            ->get()->map(fn (AttendanceRegister $r) => $r->section_id ? 's'.$r->section_id : 'g'.$r->class_group_id)->all();

        $due = [];
        foreach ($assigned->whereNotNull('section_id') as $a) {
            if (! in_array('s'.$a->section_id, $taken, true)) {
                $due[] = ['name' => $a->section?->name ?? '—'];
            }
        }
        foreach ($assigned->whereNotNull('class_group_id') as $a) {
            if (! in_array('g'.$a->class_group_id, $taken, true)) {
                $due[] = ['name' => ClassGroup::find($a->class_group_id)?->name ?? '—'];
            }
        }

        return [
            'mode' => 'due',
            'dueCount' => count($due),
            'due' => collect($due)->unique('name')->values(),
            'date' => Carbon::parse($today)->toDateString(),
            'link' => '/attendance',
        ];
    }
}
