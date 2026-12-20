<?php

namespace App\Services\Sis\Slots\HomeWidgets;

use App\Models\User;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\Timetable;
use Illuminate\Support\Carbon;

/** SIS home widget for teaching staff: the periods they teach today (including cover taken). */
class TodayTimetableWidget implements Slot
{
    public function key(): string
    {
        return 'today_timetable';
    }

    public function order(): int
    {
        return 10;
    }

    public function label(): string
    {
        return 'sis_timetable.widget.title';
    }

    /** Teaching staff only: the view permission and the take-attendance permission (teachers have both). */
    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $viewer->can('sis_timetable.view') && $viewer->can('sis_attendance.take');
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $today = Carbon::today()->toDateString();

        return [
            'date' => $today,
            'periods' => Timetable::forTeacher($viewer, $today),
        ];
    }
}
