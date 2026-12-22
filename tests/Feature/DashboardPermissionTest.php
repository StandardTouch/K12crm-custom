<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('shows a teacher no admissions figures or family names', function () {
    $school = makeSchool('dash-teacher');
    $teacher = staffIn($school, 'Teacher');
    inquiryIn($school, ['parent_name' => 'Hidden Parent']);

    $res = $this->actingAs($teacher)->withSession(['school_id' => $school->id])->get('/');
    $res->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Dashboard/Welcome')->missing('kpis')->missing('recent'));
    expect($res->getContent())->not->toContain('Hidden Parent');
});

it('shows the school administrator the full dashboard', function () {
    $school = makeSchool('dash-admin');
    $admin = staffIn($school, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])->get('/')
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Dashboard')->where('kpis.collected', 0)->has('recent'));
});

it('shows an admissions officer KPIs but no fees collected or staff table', function () {
    $school = makeSchool('dash-officer');
    $officer = staffIn($school, 'Admissions officer');

    $this->actingAs($officer)->withSession(['school_id' => $school->id])->get('/')
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Dashboard')->where('kpis.collected', null)->has('staff', 0));
});

it('shows only the own school inquiries on the dashboard', function () {
    $a = makeSchool('dash-a');
    $b = makeSchool('dash-b');
    $admin = staffIn($a, 'School administrator');
    $own = inquiryIn($a);
    $other = inquiryIn($b);

    $this->actingAs($admin)->withSession(['school_id' => $a->id])->get('/')
        ->assertInertia(fn (AssertableInertia $p) => $p->where('recent', fn ($rows) => collect($rows)->pluck('id')->all() === [$own->id]));
});

it('lets a super admin with no school open the dashboard', function () {
    $super = new User;
    $super->forceFill(['name' => 'Platform', 'email' => 'dash-super@standardtouch.test', 'password' => bcrypt('x'), 'is_super_admin' => true])->save();

    $this->actingAs($super)->get('/')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Dashboard/Welcome'));
});
