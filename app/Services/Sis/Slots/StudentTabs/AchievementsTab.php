<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Sis\Achievement;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Achievements;
use App\Services\Sis\Houses;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Slots\Slot;

/** Achievements tab (SIS-36): awards, clubs, sport, volunteer hours and participation, plus the house. */
class AchievementsTab implements Slot
{
    public function key(): string
    {
        return 'achievements';
    }

    public function order(): int
    {
        return 50;
    }

    public function label(): string
    {
        return 'sis_engagement.tab_achievements';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student
            && $viewer->can('sis_students.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $house = Houses::houseFor($subject);

        return [
            'house' => $house?->name,
            'volunteerHours' => Achievements::volunteerHours($subject),
            'items' => Achievements::forStudent($subject)->map(fn (Achievement $a) => [
                'id' => $a->id, 'kind' => $a->kind, 'title' => $a->title, 'organisation' => $a->organisation,
                'occurredOn' => $a->occurred_on?->toDateString(), 'hours' => $a->hours, 'notes' => $a->notes,
            ])->values(),
            'canEdit' => (bool) ($viewer->can('sis_students.edit') || $viewer->can('sis_reports.edit')),
        ];
    }
}
