<?php

namespace App\Services;

use App\Models\Task;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A family message that needs a reply gets one open task for the assignee.
 * The task is closed when staff send a reply on the same record.
 */
class ReplyTasks
{
    public const TITLE = 'Reply to family message';

    public static function enabled(): bool
    {
        return (bool) (Tenant::school()?->setting('reply_tasks.enabled', true) ?? true);
    }

    public static function hours(): int
    {
        return max(1, (int) (Tenant::school()?->setting('reply_tasks.hours', 24) ?? 24));
    }

    /** Opens one reply task for an inbound message, unless one is already open on this record. */
    public static function open(?Model $subject): ?Task
    {
        if (!$subject || !self::enabled()) {
            return null;
        }

        $exists = Task::where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('title', self::TITLE)
            ->whereNull('done_at')
            ->exists();
        if ($exists) {
            return null;
        }

        return Task::create([
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'assignee_id' => $subject->assignee_id ?? null,
            'title' => self::TITLE,
            'due_at' => now()->addHours(self::hours()),
        ]);
    }

    /** Closes open reply tasks on this record once staff have answered. */
    public static function close(?Model $subject): void
    {
        if (!$subject) {
            return;
        }

        Task::where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey())
            ->where('title', self::TITLE)
            ->whereNull('done_at')
            ->update(['done_at' => now()]);
    }
}
