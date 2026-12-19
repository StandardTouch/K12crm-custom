<?php

use App\Models\CalendarConnection;
use App\Models\CalendarTaskLink;
use App\Models\IntegrationSetting;
use App\Models\Task;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->school = makeSchool('crmtask');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@crmtask.test');
    $this->officer = staffIn($this->school, 'Admissions officer', 'officer@crmtask.test');
    $this->session = ['school_id' => $this->school->id];
    Tenant::set($this->school);
    IntegrationSetting::create(['service' => 'calendar', 'driver' => 'oauth', 'config' => ['google_client_id' => 'g', 'google_client_secret' => 's']]);
    CalendarConnection::create([
        'user_id' => $this->officer->id, 'provider' => 'google', 'calendar_id' => 'primary', 'status' => 'Connected',
        'access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_at' => now()->addHour(),
        'subscription_id' => 'chan-1', 'subscription_expires_at' => now()->addDays(5),
    ]);
    $this->lead = inquiryIn($this->school);
    Tenant::clear();
});

afterEach(fn () => Tenant::clear());

function crmTask(array $attrs = []): Task
{
    return inSchool(test()->school, fn () => Task::create($attrs + [
        'title' => 'Reply to the Hassan family', 'assignee_id' => test()->officer->id, 'due_at' => now()->addDay(), 'done_at' => null,
        'subject_type' => test()->lead->getMorphClass(), 'subject_id' => test()->lead->id,
    ]));
}

function setCrmTasks(bool $on): void
{
    inSchool(test()->school, fn () => \App\Services\CalendarTasks::setEnabled($on));
}

it('does not put CRM tasks on calendars until the school turns it on', function () {
    Http::fake(['*' => Http::response(['id' => 'ext-1'])]);
    crmTask();

    Http::assertNothingSent();
});

it('shows open tasks on the assignee calendar once it is on, and takes them off when done', function () {
    Http::fake(['*' => Http::response(['id' => 'ext-task-1'])]);
    $task = crmTask();
    setCrmTasks(true);

    Http::assertSent(fn ($r) => $r->method() === 'POST' && str_contains($r->body(), 'CRM task'));
    expect(inSchool($this->school, fn () => CalendarTaskLink::where('task_id', $task->id)->count()))->toBe(1);

    inSchool($this->school, fn () => Task::find($task->id)->update(['done_at' => now()]));
    Http::assertSent(fn ($r) => $r->method() === 'DELETE');
    expect(inSchool($this->school, fn () => CalendarTaskLink::where('task_id', $task->id)->count()))->toBe(0);
});

it('removes the calendar block when a task is deleted', function () {
    Http::fake(['*' => Http::response(['id' => 'ext-task-2'])]);
    setCrmTasks(true);
    $task = crmTask();

    inSchool($this->school, fn () => Task::find($task->id)->delete());

    Http::assertSent(fn ($r) => $r->method() === 'DELETE');
});

it('lets only settings editors turn the option on or off', function () {
    $this->actingAs($this->officer)->withSession($this->session)->post('/calendar/crm-tasks', ['enabled' => true])->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)->post('/calendar/crm-tasks', ['enabled' => true])->assertSessionHasNoErrors();
    expect(\App\Models\School::find($this->school->id)->setting('calendar_crm_tasks', false))->toBeTrue();
});
