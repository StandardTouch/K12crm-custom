<?php

use App\Models\Activity;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->alpha = makeSchool('alpha');
    $this->admin = staffIn($this->alpha, 'School administrator');
    $this->send = fn () => $this->actingAs($this->admin)->withSession(['school_id' => $this->alpha->id])->post('/inquiries', [
        'parent_name' => 'Test Parent', 'child_name' => 'Test Child', 'phone' => '0509111222', 'language' => 'en', 'source' => 'walk_in',
    ]);
});

it('says unassigned when there is no officer', function () {
    ($this->send)()->assertSessionHas('success', __('inquiries.createdUnassigned'));

    expect(inSchool($this->alpha, fn () => Activity::where('type', 'system')->pluck('body')->implode(' ')))->toContain('unassigned');
});

it('names the officer who got it', function () {
    $officer = staffIn($this->alpha, 'Admissions officer');

    ($this->send)()->assertSessionHas('success', __('inquiries.createdAssigned', ['name' => $officer->name]));
});

it('does not assign a deactivated officer', function () {
    $officer = staffIn($this->alpha, 'Admissions officer');
    DB::table('school_user')->where('user_id', $officer->id)->update(['active' => false]);

    ($this->send)()->assertSessionHas('success', __('inquiries.createdUnassigned'));
});
