<?php

namespace App\Services\Sis\Slots\ParentSections;

use App\Models\Guardian;
use App\Models\Sis\JournalEntry;
use App\Models\Student;
use App\Services\Sis\Journal;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Slots\Slot;

/** Family journal for early years (SIS-33). Parents see approved entries only. */
class JournalSection implements Slot
{
    public function key(): string
    {
        return 'journal';
    }

    public function order(): int
    {
        return 30;
    }

    public function label(): string
    {
        return 'sis_engagement.section_journal';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof Guardian && $subject instanceof Student && SisPolicy::canSeeStudent($viewer, $subject)
            && Journal::forParents($subject)->isNotEmpty();
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        return [
            'entries' => Journal::forParents($subject)->map(fn (JournalEntry $e) => [
                'id' => $e->id,
                'observedOn' => $e->observed_on->toDateString(),
                'milestone' => $e->milestone,
                'observation' => $e->observation,
                'photoUrl' => Journal::photoUrl($e, 'parent.sis.journal.photo'),
            ])->values(),
        ];
    }
}
