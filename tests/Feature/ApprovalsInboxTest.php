<?php

use App\Models\Offer;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->school = makeSchool('inbox-a');
    $this->manager = staffIn($this->school, 'Admissions manager');
    $this->principal = staffIn($this->school, 'Principal');
    $this->other = makeSchool('inbox-b');
    $this->otherPrincipal = staffIn($this->other, 'Principal');
    $this->app1 = applicationIn($this->school, 'Admission Approved');
    $this->review = applicationIn($this->school, 'Under Review');
    $foreign = applicationIn($this->other, 'Admission Approved');
    inSchool($this->other, fn () => Offer::create(['application_id' => $foreign->id, 'status' => 'Pending approval', 'body_en' => 'x', 'body_ar' => 'x']));
});

it('notifies this school approvers and lists what waits', function () {
    $this->actingAs($this->manager)->withSession(['school_id' => $this->school->id])->post("/applications/{$this->app1->id}/offer")->assertSessionHasNoErrors();
    expect(DB::table('notifications')->where('notifiable_id', $this->principal->id)->count())->toBe(1)
        ->and(DB::table('notifications')->whereIn('notifiable_id', [$this->otherPrincipal->id, $this->manager->id])->count())->toBe(0);

    $this->actingAs($this->principal)->withSession(['school_id' => $this->school->id]);
    $props = $this->get('/approvals')->viewData('page')['props'];
    expect(collect($props['offers'])->pluck('ref')->all())->toBe([$this->app1->ref_no])
        ->and(collect($props['decisions'])->pluck('ref')->all())->toBe([$this->review->ref_no]);
});

it('refuses an officer', function () {
    $officer = staffIn($this->school, 'Admissions officer');
    $this->actingAs($officer)->withSession(['school_id' => $this->school->id])->get('/approvals')->assertForbidden();
});
