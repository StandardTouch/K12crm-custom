<?php

use App\Models\Inquiry;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Services\Automation;
use App\Services\Messaging;
use App\Support\Tenant;
use Illuminate\Support\Carbon;

function waitingWorkflow(): Workflow
{
    return Workflow::create([
        'name' => 'Nurture', 'trigger' => 'inquiry.created', 'is_active' => true,
        'actions' => [
            ['type' => 'create_task', 'title' => 'Call parent', 'body' => ''],
            ['type' => 'wait', 'hours' => 48],
            ['type' => 'create_task', 'title' => 'Second call', 'body' => ''],
        ],
    ]);
}

it('parks a run at a wait step and does the rest only after the wait', function () {
    $school = makeSchool('wait-park');
    Tenant::set($school);
    waitingWorkflow();
    $inquiry = inquiryIn($school);

    Automation::run('inquiry.created', $inquiry, ['event' => 'created']);
    $run = WorkflowRun::first();

    expect($run->status)->toBe('Waiting')->and($run->step_index)->toBe(1)->and($run->resume_at)->not->toBeNull();
    expect(\App\Models\Task::where('title', 'Second call')->count())->toBe(0);

    // Two days later the scheduler resumes it.
    Carbon::setTestNow(now()->addHours(49));
    Automation::resume($run->fresh());
    Carbon::setTestNow();

    expect($run->fresh()->status)->toBe('Done')
        ->and(\App\Models\Task::where('title', 'Second call')->count())->toBe(1);
});

it('stops a waiting run when the parent replies, so no more messages go out', function () {
    $school = makeSchool('wait-stop');
    Tenant::set($school);
    waitingWorkflow();
    $inquiry = inquiryIn($school);
    Automation::run('inquiry.created', $inquiry, ['event' => 'created']);

    Messaging::receive('whatsapp', $inquiry, '+966501234567', 'Yes, please call me');

    $run = WorkflowRun::first();
    expect($run->status)->toBe('Stopped')->and($run->log)->toContain('Stopped: the parent replied');
    Automation::resume($run);
    expect(\App\Models\Task::where('title', 'Second call')->count())->toBe(0);
});
