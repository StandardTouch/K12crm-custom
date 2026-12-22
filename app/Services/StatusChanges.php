<?php

namespace App\Services;

use App\Models\StatusChange;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Records who changed a status, when, from what to what, and why. Shown as history on the record. */
class StatusChanges
{
    public static function record(Model $subject, ?string $from, string $to, string $actorType = 'system', ?int $actorId = null, ?string $reason = null): void
    {
        if ($from === $to) {
            return;
        }
        // The school comes from the subject, so the row is right even when no tenant is set (lifecycle jobs).
        StatusChange::create([
            'school_id' => $subject->school_id,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'reason' => $reason ? mb_substr($reason, 0, 300) : null,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public static function forDisplay(Model $subject, int $limit = 50): array
    {
        $rows = StatusChange::where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->latest('id')->limit($limit)->get();
        $names = User::whereIn('id', $rows->where('actor_type', 'staff')->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        return $rows->map(fn ($h) => [
            'from' => $h->from_status,
            'to' => $h->to_status,
            'actor_type' => $h->actor_type,
            'actor' => $h->actor_type === 'staff' ? ($names[$h->actor_id] ?? null) : null,
            'reason' => $h->reason,
            'at' => $h->created_at->format('d M H:i'),
        ])->values()->all();
    }
}
