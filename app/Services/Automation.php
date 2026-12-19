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

    /** Runs the workflows now. Called inline or from the queue job. A "wait" step parks the run until its time. */
    public static function run(string $trigger, Model $subject, array $context = []): void
    {
        $workflows = Workflow::where('trigger', $trigger)->where('is_active', true)->get();

        foreach ($workflows as $workflow) {
            $key = sprintf('wf:%d:%s:%s:%d:%s', $workflow->id, $trigger, $subject->getMorphClass(), $subject->getKey(), $context['event'] ?? 'once');

            if (WorkflowRun::where('idempotency_key', $key)->exists()) {
                continue;
            }

            ['steps' => $steps, 'decisions' => $decisions] = self::plan($workflow, $subject);

            $run = WorkflowRun::create([
                'workflow_id' => $workflow->id,
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'idempotency_key' => $key,
                'status' => 'Running',
                'log' => $decisions,
                'plan' => $steps,
                'step_index' => 0,
            ]);

            self::advance($run, $workflow, $subject, $context, 0);
        }
    }

    /** Continues a parked run after its wait. Called by the scheduler. */
    public static function resume(WorkflowRun $run): void
    {
        if ($run->status !== 'Waiting') {
            return; // stopped, done or already running: nothing to resume
        }
        $run->loadMissing('workflow');
        $subject = $run->subject_type && class_exists($run->subject_type)
            ? $run->subject_type::withoutGlobalScopes()->find($run->subject_id) : null;
        if (!$subject || !$run->workflow) {
            $run->update(['status' => 'Stopped', 'resume_at' => null]);

            return;
        }
        $run->update(['status' => 'Running', 'resume_at' => null]);
        self::advance($run, $run->workflow, $subject, [], $run->step_index + 1);
    }

    /** A parent replied: every run waiting on that subject stops, so no more automatic messages go out. */
    public static function stopWaiting(Model $subject, string $reason): int
    {
        $stopped = 0;
        WorkflowRun::where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())
            ->where('status', 'Waiting')->get()->each(function (WorkflowRun $run) use ($reason, &$stopped) {
                $log = $run->log ?? [];
                $log[] = 'Stopped: '.$reason;
                $run->update(['status' => 'Stopped', 'resume_at' => null, 'log' => $log]);
                $stopped++;
            });

        return $stopped;
    }

    /** Condition fields a branch may test. Anything else is treated as not matching. */
    public const CONDITION_FIELDS = ['stage', 'status', 'source', 'grade_id', 'campus_id', 'assignee_id', 'academic_year'];
    public const OPERATORS = ['equals', 'not_equals', 'is_empty', 'is_not_empty'];

    /**
     * The steps this workflow would take for a record, with each branch decided on the record's
     * current values. Nothing is sent or saved.
     *
     * @return array{steps: array, decisions: array}
     */
    public static function plan(Workflow $workflow, Model $subject): array
    {
        $decisions = [];
        $steps = self::flatten(array_values($workflow->actions ?? []), $subject, $decisions);

        return ['steps' => $steps, 'decisions' => $decisions];
    }

    private static function flatten(array $actions, Model $subject, array &$decisions): array
    {
        $steps = [];
        foreach ($actions as $action) {
            if (($action['type'] ?? null) === 'condition') {
                $matched = self::matches($action, $subject);
                $decisions[] = 'Branch '.self::describe($action).': '.($matched ? 'yes' : 'no');
                $branch = $matched ? ($action['yes'] ?? []) : ($action['no'] ?? []);
                $steps = array_merge($steps, self::flatten(array_values($branch), $subject, $decisions));

                continue;
            }
            $steps[] = $action;
        }

        return $steps;
    }

    public static function matches(array $condition, Model $subject): bool
    {
        $field = (string) ($condition['field'] ?? '');
        if (! in_array($field, self::CONDITION_FIELDS, true)) {
            return false;
        }

        $actual = (string) ($subject->getAttribute($field) ?? '');
        $expected = (string) ($condition['value'] ?? '');

        return match ($condition['op'] ?? 'equals') {
            'equals' => $actual === $expected,
            'not_equals' => $actual !== $expected,
            'is_empty' => $actual === '',
            'is_not_empty' => $actual !== '',
            default => false,
        };
    }

    public static function describe(array $condition): string
    {
        $op = match ($condition['op'] ?? 'equals') {
            'not_equals' => 'is not',
            'is_empty' => 'is empty',
            'is_not_empty' => 'is set',
            default => 'is',
        };
        $value = in_array($condition['op'] ?? '', ['is_empty', 'is_not_empty'], true) ? '' : ' '.($condition['value'] ?? '');

        return ($condition['field'] ?? '?').' '.$op.$value;
    }

    /**
     * Lines describing what each step would do for this record. Message previews use the same
     * text as a real send, but nothing is sent.
     *
     * @return array{decisions: array, steps: array}
     */
    public static function dryRun(Workflow $workflow, Model $subject): array
    {
        ['steps' => $steps, 'decisions' => $decisions] = self::plan($workflow, $subject);

        $lines = array_map(function (array $step) use ($subject) {
            return match ($step['type'] ?? '') {
                'assign' => 'Assign to an officer (if not already assigned)',
                'create_task' => 'Create task: '.($step['title'] ?? 'Follow up').', due in '.(int) ($step['due_hours'] ?? 24).' hour(s)',
                'send_email', 'send_whatsapp', 'send_sms' => 'Send '.(self::channelFor($step['type'])).' with subject "'.self::merge($step['subject'] ?? 'Update', $subject).'": '.self::body($step, $subject),
                'wait' => 'Wait '.max(1, min(24 * 90, (int) ($step['hours'] ?? 24))).' hour(s), then continue',
                'notify_manager' => 'Notify the manager',
                default => 'Unknown step: '.($step['type'] ?? '?'),
            };
        }, $steps);

        return ['decisions' => $decisions, 'steps' => $lines];
    }

    private static function channelFor(string $type): string
    {
        return match ($type) {
            'send_whatsapp' => 'WhatsApp',
            'send_sms' => 'SMS',
            default => 'email',
        };
    }

    private static function body(array $action, Model $subject): string
    {
        return self::merge($action['body'] ?? 'Thank you for contacting us.', $subject);
    }

    private static function merge(string $text, Model $subject): string
    {
        return str_replace(['{parent}', '{child}', '{ref}'], [
            $subject->parent_name ?? '', $subject->child_name ?? '', $subject->ref_no ?? '',
        ], $text);
    }

    /** Runs actions from $from. Stops at a wait step (parks the run) or at the end (marks it Done). */
    private static function advance(WorkflowRun $run, Workflow $workflow, Model $subject, array $context, int $from): void
    {
        $log = $run->log ?? [];
        $actions = array_values($run->plan ?? $workflow->actions ?? []);

        for ($i = $from; $i < count($actions); $i++) {
            $action = $actions[$i];
            if (($action['type'] ?? null) === 'wait') {
                $hours = max(1, min(24 * 90, (int) ($action['hours'] ?? 24)));
                $log[] = 'Waiting '.$hours.' hour(s)';
                $run->update(['status' => 'Waiting', 'step_index' => $i, 'resume_at' => now()->addHours($hours), 'log' => $log]);

                return;
            }
            $log[] = self::runAction($action, $subject, $context);
        }

        $run->update(['status' => 'Done', 'step_index' => max(0, count($actions) - 1), 'resume_at' => null, 'log' => $log]);
        $workflow->increment('runs_count');
    }

    private static function runAction(array $action, Model $subject, array $context): string
    {
        $type = $action['type'] ?? '';

        return match ($type) {
            'assign' => self::assign($subject),
            'create_task' => self::task($subject, $action['title'] ?? 'Follow up', (int) ($action['due_hours'] ?? 24)),
            'send_email', 'send_whatsapp', 'send_sms' => self::message($type, $subject, $action),
            'notify_manager' => 'Manager notified',
            'wait' => 'Waited',
            default => 'Skipped: unknown action '.$type,
        };
    }

    private static function assign(Model $subject): string
    {
        if ($subject instanceof Inquiry && !$subject->assignee_id) {
            $subject->update(['assignee_id' => Assignment::forLead($subject)]);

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
        $body = self::body($action, $subject);

        Messaging::send($channel, $subject, $to, $action['subject'] ?? 'Update', $body,
            'auto:'.$type.':'.$subject->getMorphClass().':'.$subject->getKey().':'.md5($body), null);

        return 'Sent '.$channel.' message';
    }
}
