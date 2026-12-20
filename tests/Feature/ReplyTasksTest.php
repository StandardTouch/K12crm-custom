<?php

use App\Models\School;
use App\Models\Task;
use App\Services\Messaging;
use App\Services\ReplyTasks;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('reply-tasks');
    $this->lead = inquiryIn($this->school);
    Tenant::set($this->school);
});

afterEach(fn () => Tenant::clear());

function replyTasksFor($lead)
{
    return Task::where('subject_type', $lead->getMorphClass())
        ->where('subject_id', $lead->getKey())
        ->where('title', ReplyTasks::TITLE)
        ->get();
}

it('opens one reply task when a family message comes in', function () {
    Messaging::receive('whatsapp', $this->lead, '+971500000001', 'Is the uniform list ready?');
    Messaging::receive('whatsapp', $this->lead, '+971500000001', 'Hello? Any update?');

    $tasks = replyTasksFor($this->lead);
    expect($tasks)->toHaveCount(1)
        ->and($tasks->first()->done_at)->toBeNull()
        ->and($tasks->first()->due_at->diffInHours(now(), true))->toBeGreaterThanOrEqual(23)
        ->and($tasks->first()->due_at->diffInHours(now(), true))->toBeLessThanOrEqual(25);
});

it('closes the open reply task once staff answer', function () {
    Messaging::receive('whatsapp', $this->lead, '+971500000001', 'Question?');
    Messaging::send('whatsapp', $this->lead, '+971500000001', '', 'Yes, it is ready.');

    expect(replyTasksFor($this->lead)->first()->done_at)->not->toBeNull();

    // A new message after the reply opens a fresh task.
    Messaging::receive('whatsapp', $this->lead, '+971500000001', 'Thanks, one more thing');
    expect(replyTasksFor($this->lead))->toHaveCount(2);
});

it('uses the assignee of the record', function () {
    $staff = staffIn($this->school, 'Admissions officer', 'adm@reply-tasks.test');
    Tenant::set($this->school);
    $this->lead->update(['assignee_id' => $staff->id]);
    Messaging::receive('whatsapp', $this->lead->fresh(), '+971500000001', 'Hi');

    expect(replyTasksFor($this->lead)->first()->assignee_id)->toBe($staff->id);
});

it('does nothing when the school turns the setting off', function () {
    $fresh = School::find($this->school->id);
    $fresh->update(['settings' => array_replace($fresh->settings ?? [], ['reply_tasks' => ['enabled' => false]])]);
    Tenant::set(School::find($this->school->id));

    Messaging::receive('whatsapp', $this->lead, '+971500000001', 'Hi');

    expect(replyTasksFor($this->lead))->toHaveCount(0);
});
