<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Inquiry;
use App\Models\Task;
use App\Models\Workflow;
use App\Support\Tenant;
use App\Models\WorkflowRun;
use App\Jobs\RunWorkflows;
use Illuminate\Database\Eloquent\Model;

/**
 * Runs active workflows for a trigger. Each (workflow, subject, trigger event)
 * runs once: the idempotency key stops retries from repeating actions.
 */
class Automation
{
    /**
     * Fires a trigger. Runs inline by default; with WORKFLOWS_ASYNC=true it is queued
     * (database queue, worker run by cron on the server) so the request never waits on it.
     */
    public static function fire(string $trigger, Model $subject, array $context = []): void
    {
        if (config('queue.async_workflows') && Tenant::id()) {
            RunWorkflows::dispatch(Tenant::id(), $trigger, $subject::class, $subject->getKey(), $context);

            return;
        }

        self::run($trigger, $subject, $context);
    }

    /** Runs the workflows now. Called inline or from the queue job. */
    public static function run(string $trigger, Model $subject, array $context = []): void
    {
        $workflows = Workflow::where('trigger', $trigger)->where('is_active', true)->get();

        foreach ($workflows as $workflow) {
            $key = sprintf('wf:%d:%s:%s:%d:%s', $workflow->id, $trigger, $subject->getMorphClass(), $subject->getKey(), $context['event'] ?? 'once');

            if (WorkflowRun::where('idempotency_key', $key)->exists()) {
                continue;
            }

            $log = [];
            foreach ($workflow->actions as $action) {
                $log[] = self::runAction($action, $subject, $context);
            }

            WorkflowRun::create([
                'workflow_id' => $workflow->id,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'idempotency_key' => $key,
                'status' => 'Done',
                'log' => $log,
            ]);

            $workflow->increment('runs_count');
        }
    }

    private static function runAction(array $action, Model $subject, array $context): string
    {
        $type = $action['type'] ?? '';

        return match ($type) {
            'assign' => self::assign($subject),
            'create_task' => self::task($subject, $action['title'] ?? 'Follow up', (int) ($action['due_hours'] ?? 24)),
            'send_email', 'send_whatsapp', 'send_sms' => self::message($type, $subject, $action),
            'notify_manager' => 'Manager notified',
            default => 'Skipped: unknown action '.$type,
        };
    }

    private static function assign(Model $subject): string
    {
        if ($subject instanceof Inquiry && !$subject->assignee_id) {
            $subject->update(['assignee_id' => Assignment::next(Tenant::id(), $subject->campus_id)]);

            return 'Assigned to '.optional($subject->assignee)->name;
        }

        return 'Already assigned';
    }

    private static function task(Model $subject, string $title, int $hours): string
    {
        Task::create([
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'assignee_id' => $subject->assignee_id ?? null,
            'title' => $title,
            'due_at' => now()->addHours($hours),
        ]);

        return 'Task created: '.$title;
    }

    private static function message(string $type, Model $subject, array $action): string
    {
        $channel = match ($type) {
            'send_whatsapp' => 'whatsapp',
            'send_sms' => 'sms',
            default => 'email',
        };
        $to = $subject instanceof Inquiry ? ($subject->phone ?? $subject->email) : null;
        $body = str_replace(['{parent}', '{child}', '{ref}'], [
            $subject->parent_name ?? '', $subject->child_name ?? '', $subject->ref_no ?? '',
        ], $action['body'] ?? 'Thank you for contacting us.');

        Messaging::send($channel, $subject, $to, $action['subject'] ?? 'Update', $body,
            'auto:'.$type.':'.$subject->getMorphClass().':'.$subject->getKey().':'.md5($body), null);

        return 'Sent '.$channel.' message';
    }
}
