<?php

namespace App\Services\Sis\Slots\HomeWidgets;

use App\Models\User;
use App\Services\Sis\Houses;
use App\Services\Sis\Slots\Slot;

/** House points leaderboard for staff home (SIS-35): the running competition, or all points when none is running. */
class HouseLeaderboardWidget implements Slot
{
    public function key(): string
    {
        return 'houses';
    }

    public function order(): int
    {
        return 30;
    }

    public function label(): string
    {
        return 'sis_engagement.widget_houses';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $viewer->can('sis.access') && Houses::all()->isNotEmpty();
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $board = Houses::leaderboard();

        return [
            'competition' => $board['competition'],
            'rows' => $board['rows'],
        ];
    }
}
