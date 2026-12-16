<?php

use App\Jobs\RunWorkflows;
use App\Models\Inquiry;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use Illuminate\Support\Facades\Queue;

it('queues workflow runs when async workflows are on, and runs them once per trigger', function () {
    $school = makeSchool('alpha');
    $inquiry = inquiryIn($school);

    config(['queue.async_workflows' => true]);
    Queue::fake();

    inSchool($school, fn () => \App\Services\Automation::fire('inquiry.created', $inquiry));

    Queue::assertPushed(RunWorkflows::class, fn ($job) => $job->schoolId === $school->id && $job->trigger === 'inquiry.created');
});

it('runs a queued workflow job inside its own school and skips repeats', function () {
    $school = makeSchool('alpha');
    staffIn($school, 'Admissions officer');
    $inquiry = inquiryIn($school);
    Workflow::create(['school_id' => $school->id, 'name' => 'Assign on create', 'trigger' => 'inquiry.created', 'actions' => [['type' => 'assign']], 'is_active' => true]);

    $job = new RunWorkflows($school->id, 'inquiry.created', Inquiry::class, $inquiry->id);
    $job->handle();
    $job->handle();

    expect(WorkflowRun::count())->toBe(1);
    expect(Inquiry::withoutGlobalScopes()->find($inquiry->id)->assignee_id)->not->toBeNull();
});
