<?php

use App\Models\PlatformAuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

function supportSuper(): User
{
    $u = new User;
    $u->forceFill(['name' => 'Platform', 'email' => 'support-'.uniqid().'@standardtouch.test', 'password' => bcrypt('x'), 'is_super_admin' => true])->save();

    return $u;
}

it('refuses to enter support mode without a reason', function () {
    $school = makeSchool('sm-noreason');
    $this->actingAs(supportSuper())->post("/platform/schools/{$school->id}/enter")->assertSessionHasErrors('reason');
    expect(session('support_school_id'))->toBeNull();
});

it('stores the reason on support.enter', function () {
    $school = makeSchool('sm-reason');
    $this->actingAs(supportSuper())->post("/platform/schools/{$school->id}/enter", ['reason' => 'Ticket 123 check']);
    expect(PlatformAuditLog::where('action', 'support.enter')->first()->details['reason'])->toBe('Ticket 123 check');
});

it('logs a write made in support mode, but not reads', function () {
    $school = makeSchool('sm-write');
    $super = supportSuper();
    $this->actingAs($super)->post("/platform/schools/{$school->id}/enter", ['reason' => 'Ticket 123 check']);

    $this->get('/inquiries');
    expect(PlatformAuditLog::where('action', 'support.write')->count())->toBe(0);

    $this->post('/notifications/read-all');
    $row = PlatformAuditLog::where('action', 'support.write')->firstOrFail();
    expect($row->details['route'])->toBe('notifications/read-all')->and($row->details)->toHaveKey('status')->and($row->school_id)->toBe($school->id);
});

it('ends support mode after the time limit', function () {
    $school = makeSchool('sm-expire');
    $super = supportSuper();
    $this->actingAs($super)->post("/platform/schools/{$school->id}/enter", ['reason' => 'Ticket 123 check']);

    config(['session.idle_minutes' => 0]);
    $this->travel(61)->minutes();
    $this->get('/')->assertRedirect('/platform/schools');

    expect(PlatformAuditLog::where('action', 'support.expire')->exists())->toBeTrue();
    expect(inSchool($school, fn () => Gate::forUser($super)->allows('inquiries.view')))->toBeFalse();
});

it('treats a session with no expiry as expired', function () {
    $school = makeSchool('sm-noexp');
    $this->actingAs(supportSuper())->withSession(['support_school_id' => $school->id, 'school_id' => $school->id])
        ->get('/')->assertRedirect('/platform/schools');
});

it('shows support visits to the school administrator, and not to another school', function () {
    $a = makeSchool('sm-a');
    $b = makeSchool('sm-b');
    $this->actingAs(supportSuper())->post("/platform/schools/{$a->id}/enter", ['reason' => 'Ticket 123 check']);
    auth('web')->logout();

    $adminA = staffIn($a, 'School administrator');
    $adminB = staffIn($b, 'School administrator');

    $this->actingAs($adminA)->withSession(['school_id' => $a->id])->get('/security/access-log')
        ->assertInertia(fn ($p) => $p->has('support', 1));
    $this->actingAs($adminB)->withSession(['school_id' => $b->id])->get('/security/access-log')
        ->assertInertia(fn ($p) => $p->has('support', 0));
});

it('accepts user.delete in the platform audit filter and adds a details column to the CSV', function () {
    $super = supportSuper();
    $this->actingAs($super)->get('/platform/audit?action=user.delete')->assertOk();
    $this->actingAs($super)->get('/platform/audit/export.csv')->assertOk();
    expect($this->actingAs($super)->get('/platform/audit/export.csv')->streamedContent())->toContain('details');
});
