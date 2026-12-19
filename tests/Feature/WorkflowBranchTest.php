<?php

use App\Models\Inquiry;
use App\Models\Message;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Services\Automation;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('branches');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->reviewer = staffIn($this->school, 'Academic reviewer', 'rev@branches.test');
    $this->session = ['school_id' => $this->school->id];
    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    $this->lead = Inquiry::create([
        'parent_name' => 'Parent B', 'child_name' => 'Child B', 'phone' => '0501234567', 'email' => 'b@example.test',
        'source' => 'Instagram', 'ref_no' => 'INQ-B-1',
    ]);
    $this->workflow = Workflow::create([
        'name' => 'Instagram follow up', 'trigger' => 'inquiry.created', 'is_active' => true,
        'actions' => [
            ['type' => 'create_task', 'title' => 'Call back', 'due_hours' => 2],
            ['type' => 'condition', 'field' => 'source', 'op' => 'equals', 'value' => 'Instagram',
                'yes' => [['type' => 'send_email', 'subject' => 'Thanks {parent}', 'body' => 'Hi {parent}, about {child}']],
                'no' => [['type' => 'send_sms', 'subject' => 'Hi', 'body' => 'Hi from the school']]],
            ['type' => 'wait', 'hours' => 1],
        ],
    ]);
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

it('plans only the branch that matches, and dry-runs without sending', function () {
    Tenant::set($this->school);
    $lead = Inquiry::find($this->lead->id);
    $result = Automation::dryRun($this->workflow, $lead);

    expect($result['decisions'])->toBe(['Branch source is Instagram: yes'])
        ->and(implode(' | ', $result['steps']))->toContain('Create task: Call back, due in 2 hour(s)')
        ->and(implode(' | ', $result['steps']))->toContain('Send email with subject "Thanks Parent B": Hi Parent B, about Child B')
        ->and(implode(' | ', $result['steps']))->not->toContain('SMS')
        ->and(Message::count())->toBe(0)
        ->and(WorkflowRun::count())->toBe(0);
    Tenant::clear();
});

it('decides the branch when the run starts, and runs the stored plan', function () {
    Tenant::set($this->school);
    Automation::run('inquiry.created', Inquiry::find($this->lead->id), ['event' => 'created']);

    $run = WorkflowRun::first();
    expect($run->status)->toBe('Waiting')
        ->and(collect($run->plan)->pluck('type')->all())->toBe(['create_task', 'send_email', 'wait'])
        ->and($run->log[0])->toBe('Branch source is Instagram: yes')
        ->and($run->log[1])->toBe('Task created: Call back');

    // The lead's source changes after the run started. The run keeps its plan.
    Inquiry::find($this->lead->id)->update(['source' => 'Walk-in']);
    Automation::resume($run->fresh());

    expect(WorkflowRun::first()->status)->toBe('Done')
        ->and(Message::where('channel', 'email')->count())->toBe(1)
        ->and(Message::where('channel', 'sms')->count())->toBe(0);
    Tenant::clear();
});

it('takes the no branch when the value differs', function () {
    Tenant::set($this->school);
    Inquiry::find($this->lead->id)->update(['source' => 'Walk-in']);
    $result = Automation::dryRun($this->workflow, Inquiry::find($this->lead->id));

    expect($result['decisions'])->toBe(['Branch source is Instagram: no'])
        ->and(implode(' | ', $result['steps']))->toContain('Send SMS with subject "Hi": Hi from the school');
    Tenant::clear();
});

it('creates a workflow with a branch from the form, and runs its dry run for admins only', function () {
    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/automation', [
            'name' => 'Branch built in form', 'trigger' => 'inquiry.created', 'actions' => ['assign'],
            'branch' => ['field' => 'source', 'op' => 'not_equals', 'value' => 'Referral', 'yes' => ['create_task'], 'no' => ['send_sms']],
        ])->assertRedirect();

    Tenant::set($this->school);
    $created = Workflow::where('name', 'Branch built in form')->first();
    expect(collect($created->actions)->last()['type'])->toBe('condition')
        ->and(collect($created->actions)->last()['no'][0]['type'])->toBe('send_sms');
    Tenant::clear();

    $this->actingAs($this->admin)->withSession($this->session)
        ->postJson('/automation/'.$this->workflow->id.'/dry-run', [])
        ->assertOk()->assertJsonPath('subject', 'Inquiry #'.Inquiry::withoutGlobalScopes()->latest('id')->value('id'));

    $this->actingAs($this->reviewer)->withSession($this->session)
        ->postJson('/automation/'.$this->workflow->id.'/dry-run', [])->assertForbidden();
});
