<?php

use App\Models\ContactPreference;
use App\Models\Message;
use App\Models\Task;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Services\Automation;
use App\Services\Broadcasts;
use App\Services\ReplyTasks;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('steps');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->manager = staffIn($this->school, 'Admissions manager');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@steps.test');
    $this->lead = inquiryIn($this->school, ['email' => 'lead@example.test', 'phone' => '+966500000009', 'language' => 'ar']);
    Tenant::set($this->school);
});

function stepRun(array $steps): WorkflowRun
{
    $workflow = Workflow::create(['name' => 'W'.Workflow::count(), 'trigger' => 'x.y', 'is_active' => true, 'actions' => $steps]);
    Automation::run('x.y', test()->lead->fresh(), ['event' => 'e'.$workflow->id]);

    return WorkflowRun::latest('id')->first();
}

it('emails the email address in the lead language', function () {
    stepRun([['type' => 'send_email', 'body_en' => 'Hi', 'body_ar' => 'مرحبًا {parent}']]);

    $message = Message::where('idempotency_key', 'like', 'wf:%')->first();
    expect($message->to_address)->toBe('lead@example.test')->and($message->body)->toBe('مرحبًا Test Parent');
});

it('respects an opt-out', function () {
    ContactPreference::create(['contact' => '+966500000009', 'channel' => 'all', 'kind' => 'opt_out']);

    $run = stepRun([['type' => 'send_whatsapp', 'body_en' => 'Hi']]);

    $message = Message::where('idempotency_key', 'like', 'wf:%')->first();
    expect($message->status)->toBe('Skipped')->and($message->error)->toBe('opted_out')
        ->and($message->provider_message_id)->toBeNull()
        ->and($run->log)->toContain('Skipped: contact opted out');
});

it('notifies the managers', function () {
    stepRun([['type' => 'notify_manager', 'body_en' => 'Look at {ref}']]);

    $notification = $this->manager->notifications()->where('data->kind', 'crm.workflow')->first();
    expect($notification->data['kind'])->toBe('crm.workflow')->and($notification->data['school_id'])->toBe($this->school->id);
});

it('does not close reply tasks on a broadcast', function () {
    $task = Task::create(['subject_type' => $this->lead->getMorphClass(), 'subject_id' => $this->lead->id, 'title' => ReplyTasks::TITLE, 'due_at' => now()]);
    $campaign = \App\Models\MarketingCampaign::create(['name' => 'C', 'channel' => 'whatsapp', 'spend_minor' => 0]);
    $this->lead->update(['source' => 'meta']);

    expect(Broadcasts::send($campaign, 'meta', 'Hi', $this->admin->id)['sent'])->toBe(1)
        ->and($task->fresh()->done_at)->toBeNull();
});

it('creates, edits and deletes workflows with step content', function () {
    Tenant::clear();
    $session = ['school_id' => $this->school->id];
    $this->actingAs($this->admin)->withSession($session)->post('/automation', [
        'name' => 'N', 'trigger' => 'inquiry.created', 'actions' => [['type' => 'send_email', 'subject_en' => 'S', 'body_en' => 'B', 'body_ar' => 'ع']],
    ])->assertSessionHasNoErrors();
    $workflow = Workflow::withoutGlobalScopes()->where('name', 'N')->first();
    expect($workflow->actions[0]['body_ar'])->toBe('ع');

    $this->actingAs($this->admin)->withSession($session)->put('/automation/'.$workflow->id, [
        'name' => 'N2', 'trigger' => 'inquiry.created', 'actions' => ['create_task'],
        'branch' => ['field' => 'source', 'op' => 'equals', 'value' => 'x', 'yes' => [['type' => 'wait', 'hours' => 2]], 'no' => []],
    ])->assertSessionHasNoErrors();
    expect($workflow->fresh()->name)->toBe('N2')->and($workflow->fresh()->actions[1]['yes'][0]['hours'])->toBe(2);

    $this->actingAs($this->reviewer)->withSession($session)->delete('/automation/'.$workflow->id)->assertForbidden();

    $other = makeSchool('stepsother');
    $foreign = inSchool($other, fn () => Workflow::create(['name' => 'F', 'trigger' => 'inquiry.created', 'is_active' => true, 'actions' => []]));
    $this->actingAs($this->admin)->withSession($session)->delete('/automation/'.$foreign->id)->assertNotFound();
    $this->actingAs($this->admin)->withSession($session)->delete('/automation/'.$workflow->id)->assertRedirect();
    expect(Workflow::withoutGlobalScopes()->find($workflow->id))->toBeNull();
});
