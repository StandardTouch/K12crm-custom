<?php

namespace App\Services;

use App\Models\CalendarConnection;
use App\Models\CalendarTaskLink;
use App\Models\Task;
use App\Services\Calendars\CalendarApi;
use App\Support\Tenant;
use Throwable;

/**
 * Open CRM tasks with a due time can be shown on the assignee's own calendar, as a short block at
 * the due time. Off by default: a school turns it on from the calendar page. Done tasks come off.
 * Calendar changes never change the task.
 */
class CalendarTasks
{
    public const LENGTH_MINUTES = 30;

    public static function enabled(): bool
    {
        return (bool) (Tenant::school()?->setting('calendar_crm_tasks', false) ?? false);
    }

    public static function push(Task $task): void
    {
        if (! self::enabled()) {
            return;
        }
        $links = CalendarTaskLink::where('task_id', $task->id)->get();
        $wanted = ! $task->done_at && $task->due_at && $task->assignee_id;
        $connections = $wanted
            ? CalendarConnection::where('user_id', $task->assignee_id)->where('status', 'Connected')->get()
            : collect();

        foreach ($links as $link) {
            if (! $connections->contains('id', $link->calendar_connection_id)) {
                self::removeLink($link);
            }
        }

        foreach ($connections as $conn) {
            $link = $links->firstWhere('calendar_connection_id', $conn->id);
            $fingerprint = sha1($task->title.'|'.$task->due_at->utc()->toIso8601String());
            if ($link && $link->fingerprint === $fingerprint) {
                continue;
            }
            try {
                $externalId = CalendarApi::save($conn, $link?->external_id, [
                    'title' => 'CRM task: '.$task->title,
                    'start' => $task->due_at,
                    'end' => $task->due_at->copy()->addMinutes(self::LENGTH_MINUTES),
                    'location' => '',
                    'description' => 'Open task in the school CRM. Mark it done there.',
                ]);
                if ($link) {
                    $link->update(['fingerprint' => $fingerprint]);
                } else {
                    CalendarTaskLink::create([
                        'task_id' => $task->id, 'calendar_connection_id' => $conn->id,
                        'external_id' => $externalId, 'fingerprint' => $fingerprint,
                    ]);
                }
            } catch (Throwable $e) {
                // A calendar that refuses the event does not stop the task from being saved.
                report($e);
            }
        }
    }

    public static function remove(Task $task): void
    {
        CalendarTaskLink::where('task_id', $task->id)->get()->each(fn ($link) => self::removeLink($link));
    }

    /** Turning it on shows every open task; turning it off takes them all off. */
    public static function setEnabled(bool $on): void
    {
        $school = Tenant::school();
        $school->update(['settings' => array_replace($school->settings ?? [], ['calendar_crm_tasks' => $on])]);

        if ($on) {
            Task::whereNull('done_at')->whereNotNull('due_at')->whereNotNull('assignee_id')->get()->each(fn ($t) => self::push($t));
        } else {
            CalendarTaskLink::all()->each(fn ($link) => self::removeLink($link));
        }
    }

    private static function removeLink(CalendarTaskLink $link): void
    {
        $conn = CalendarConnection::find($link->calendar_connection_id);
        try {
            if ($conn) {
                CalendarApi::remove($conn, $link->external_id);
            }
        } catch (Throwable $e) {
            report($e);
        }
        $link->delete();
    }
}
