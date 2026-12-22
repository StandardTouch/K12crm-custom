<?php

use App\Services\CrmNotify;
use App\Services\Tickets;
use App\Support\Tenant;
use Inertia\Testing\AssertableInertia;

it('notifies the new assignee once, in the record school, and translates it', function () {
    $school = makeSchool('notify');
    $admin = staffIn($school, 'School administrator');
    $officer = staffIn($school, 'Admissions officer');
    $lead = inquiryIn($school);
    $officer->notifications()->delete();
    $session = ['school_id' => $school->id];

    inSchool($school, fn () => $lead->update(['assignee_id' => null]));
    $this->actingAs($admin)->withSession($session)->post('/inquiries/'.$lead->id.'/assign', ['assignee_id' => $officer->id]);
    $this->actingAs($admin)->withSession($session)->post('/inquiries/'.$lead->id.'/assign', ['assignee_id' => $officer->id]);
    expect($officer->notifications()->count())->toBe(1);

    $other = makeSchool('notifyother');
    $officer->schools()->attach($other->id);
    CrmNotify::send($other->id, [$officer->id], 'workflow', ['workflow' => 'w', 'text' => 't'], null);
    Tenant::set($school);
    expect($officer->schoolNotifications()->count())->toBe(1);

    app()->setLocale('ar');
    expect(__('messaging.notify.lead_assigned', ['name' => 'x', 'ref' => 'y']))->toContain('تم إسناد');
    Tenant::clear();
    $this->actingAs($officer)->withSession($session)->get('/notifications')
        ->assertInertia(fn (AssertableInertia $p) => $p->has('items', 1)->where('alerts.unread', 1));
});

it('sends SLA breaches to the ticket school when each school is checked in turn', function () {
    $a = makeSchool('slaa');
    $b = makeSchool('slab');
    $manager = staffIn($b, 'Admissions manager');
    inSchool($b, fn () => Tickets::open(['subject' => 's', 'body' => 'b'], 'portal', null));
    $this->travel(20)->days();

    // The cron runs the check once inside each school.
    inSchool($a, fn () => Tickets::checkBreaches());
    inSchool($b, fn () => Tickets::checkBreaches());

    expect($manager->notifications()->first()->data['school_id'])->toBe($b->id);
});
