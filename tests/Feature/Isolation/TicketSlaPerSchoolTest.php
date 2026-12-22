<?php

use App\Models\Ticket;
use App\Models\Workflow;
use App\Models\WorkflowRun;
use App\Services\Tickets;
use App\Support\Tenant;

beforeEach(function () {
    $this->a = makeSchool('sla-scope-a');
    $this->b = makeSchool('sla-scope-b');

    foreach ([$this->a, $this->b] as $school) {
        inSchool($school, fn () => Workflow::create([
            'name' => 'Breach alert', 'trigger' => 'ticket.sla_breached', 'is_active' => true,
            'actions' => [['type' => 'create_task', 'title' => 'Chase ticket', 'body' => '']],
        ]));
    }

    // One overdue ticket and one ticket still inside its SLA, in each school.
    $this->overdueA = inSchool($this->a, fn () => openOverdueTicket('Bus late A'));
    $this->activeA = inSchool($this->a, fn () => Tickets::open(['subject' => 'Fee query A', 'body' => 'Question'], 'portal', null));
    $this->overdueB = inSchool($this->b, fn () => openOverdueTicket('Bus late B'));
    $this->activeB = inSchool($this->b, fn () => Tickets::open(['subject' => 'Fee query B', 'body' => 'Question'], 'portal', null));
});

function openOverdueTicket(string $subject): Ticket
{
    $ticket = Tickets::open(['subject' => $subject, 'body' => 'Late again', 'priority' => 'urgent'], 'portal', null);
    $ticket->update(['sla_due_at' => now()->subHour()]);

    return $ticket->fresh();
}

it('each school breaches only its own tickets and fires only its own workflows', function () {
    foreach ([$this->a, $this->b] as $school) {
        Tenant::set($school);
        Tickets::checkBreaches();
        Tenant::clear();
    }

    expect(Ticket::withoutGlobalScopes()->where('school_id', $this->a->id)->where('sla_breached', true)->pluck('id')->all())
        ->toBe([$this->overdueA->id]);
    expect(Ticket::withoutGlobalScopes()->where('school_id', $this->b->id)->where('sla_breached', true)->pluck('id')->all())
        ->toBe([$this->overdueB->id]);

    $runsA = WorkflowRun::withoutGlobalScopes()->where('school_id', $this->a->id)->get();
    $runsB = WorkflowRun::withoutGlobalScopes()->where('school_id', $this->b->id)->get();

    expect($runsA)->toHaveCount(1)
        ->and($runsA->first()->subject_type)->toBe($this->overdueA->getMorphClass())
        ->and($runsA->first()->subject_id)->toBe($this->overdueA->id);
    expect($runsB)->toHaveCount(1)
        ->and($runsB->first()->subject_id)->toBe($this->overdueB->id);
});

it('a second sweep breaches nothing new', function () {
    Tenant::set($this->a);
    expect(Tickets::checkBreaches())->toHaveCount(1)
        ->and(Tickets::checkBreaches())->toHaveCount(0);
    Tenant::clear();
});

it('checkBreaches with no school returns [] and changes nothing', function () {
    Tenant::clear();

    expect(Tickets::checkBreaches())->toBe([])
        ->and(Ticket::withoutGlobalScopes()->where('sla_breached', true)->count())->toBe(0)
        ->and(WorkflowRun::withoutGlobalScopes()->count())->toBe(0);
});
