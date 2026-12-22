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
            'not_equals' => __('ui.dry_run.is_not'),
            'is_empty' => __('ui.dry_run.is_empty'),
            'is_not_empty' => __('ui.dry_run.is_set'),
            default => __('ui.dry_run.is'),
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
                'assign' => __('ui.dry_run.assign_to_an_officer_if'),
                'create_task' => __('ui.dry_run.create_task_due_in_hour', ['title' => $step['title'] ?? __('ui.dry_run.follow_up'), 'hours' => (int) ($step['due_hours'] ?? 24)]),
                'send_email', 'send_whatsapp', 'send_sms' => __('ui.dry_run.send_with_subject', ['channel' => self::channelFor($step['type']), 'subject' => self::merge($step['subject_en'] ?? $step['subject'] ?? 'Update', $subject), 'body' => self::body($step, $subject)]),
                'wait' => __('ui.dry_run.wait_hour_s_then_continue', ['hours' => max(1, min(24 * 90, (int) ($step['hours'] ?? 24)))]),
                'notify_manager' => __('ui.dry_run.notify_the_managers', ['body' => self::merge($step['body_en'] ?? $step['body'] ?? '', $subject)]),
                default => __('ui.dry_run.unknown_step', ['type' => $step['type'] ?? '?']),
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
        return self::merge($action['body_en'] ?? $action['body'] ?? 'Thank you for contacting us.', $subject);
    }

    /**
     * Who to write to about a record.
     *
     * @return array{email: ?string, phone: ?string, language: string, name: string, child: string}
     */
    public static function contactFor(Model $subject): array
    {
        if ($subject instanceof Inquiry) {
            return ['email' => $subject->email, 'phone' => $subject->phone, 'language' => MessageTemplates::languageOf($subject),
                'name' => (string) $subject->parent_name, 'child' => (string) $subject->child_name];
        }

        $application = match (true) {
            $subject instanceof Application => $subject,
            $subject instanceof \App\Models\Offer, $subject instanceof \App\Models\Document, $subject instanceof \App\Models\Invoice => $subject->application,
            $subject instanceof \App\Models\Installment => $subject->invoice?->application,
            default => null,
        };
        $invoice = match (true) {
            $subject instanceof \App\Models\Invoice => $subject,
            $subject instanceof \App\Models\Installment => $subject->invoice,
            default => null,
        };
        $family = $subject instanceof \App\Models\Ticket ? $subject->family : ($application?->family ?? $invoice?->family);

        return [
            'email' => $family?->primary_email, 'phone' => $family?->primary_phone,
            'language' => MessageTemplates::languageOf($family),
            'name' => (string) $family?->name, 'child' => (string) ($application?->student ?? $invoice?->student)?->fullName(),
        ];
    }

    private static function merge(string $text, Model $subject): string
    {
        $c = self::contactFor($subject);

        return str_replace(['{parent}', '{child}', '{ref}'], [
            $subject->parent_name ?? $c['name'], $subject->child_name ?? $c['child'], $subject->ref_no ?? '',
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
            // The index is the position in the stored plan, so a resumed run never sends a step twice.
            $log[] = self::runAction($action, $subject, $context, $run, $workflow, $i);
        }

        $run->update(['status' => 'Done', 'step_index' => max(0, count($actions) - 1), 'resume_at' => null, 'log' => $log]);
        $workflow->increment('runs_count');
    }

    private static function runAction(array $action, Model $subject, array $context, WorkflowRun $run, Workflow $workflow, int $index): string
    {
        $type = $action['type'] ?? '';

        return match ($type) {
            'assign' => self::assign($subject),
            'create_task' => self::task($subject, $action['title'] ?? 'Follow up', (int) ($action['due_hours'] ?? 24)),
            'send_email', 'send_whatsapp', 'send_sms' => self::message($type, $subject, $action, $run, $index),
            'notify_manager' => self::notifyManager($subject, $action, $workflow),
            'wait' => 'Waited',
            default => 'Skipped: unknown action '.$type,
        };
    }

    private static function assign(Model $subject): string
    {
        if ($subject instanceof Inquiry && !$subject->assignee_id) {
            $subject->update(['assignee_id' => Assignment::forLead($subject)]);
            CrmNotify::leadAssigned($subject, null);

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

    private static function message(string $type, Model $subject, array $action, WorkflowRun $run, int $index): string
    {
        $channel = match ($type) {
            'send_whatsapp' => 'whatsapp',
            'send_sms' => 'sms',
            default => 'email',
        };
        $contact = self::contactFor($subject);
        $to = $channel === 'email' ? $contact['email'] : $contact['phone'];
        if (! $to) {
            return 'Skipped: no '.($channel === 'email' ? 'email address' : 'phone number');
        }

        $lang = $contact['language'];
        $line = self::merge($action['subject_'.$lang] ?? $action['subject_en'] ?? $action['subject'] ?? 'Update', $subject);
        $body = self::merge($action['body_'.$lang] ?? $action['body_en'] ?? $action['body'] ?? '', $subject);
        if (trim($body) === '') {
            return 'Skipped: no message text';
        }

        $message = Messaging::send($channel, $subject, $to, $line, $body, 'wf:'.$run->id.':'.$index, null, purpose: Messaging::AUTOMATED);

        return match ($message?->status) {
            null => 'Already sent',
            'Sent' => 'Sent '.$channel.' to '.$to,
            'Skipped' => 'Skipped: contact opted out',
            'Not configured' => 'Not sent: '.$channel.' is not set up',
            default => 'Failed: '.$message->error,
        };
    }

    private static function notifyManager(Model $subject, array $action, Workflow $workflow): string
    {
        $text = self::merge($action['body_en'] ?? $action['body'] ?? $action['title'] ?? '', $subject);
        $count = CrmNotify::workflowNotice($subject, $text, $workflow->name);

        return $count ? 'Manager notified ('.$count.')' : 'No manager to notify';
    }
}
