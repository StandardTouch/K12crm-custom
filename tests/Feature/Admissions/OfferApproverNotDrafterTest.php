<?php

use App\Models\Offer;
use App\Models\OfferStatusHistory;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->manager = staffIn($this->school, 'Admissions manager');
    $this->principal = staffIn($this->school, 'Principal');
    $this->app1 = applicationIn($this->school, 'Admission Approved');
});

function asStaff($test, $user)
{
    return $test->actingAs($user)->withSession(['school_id' => $test->school->id]);
}

function draftedOffer($test): Offer
{
    asStaff($test, $test->manager)->post("/applications/{$test->app1->id}/offer")->assertSessionHasNoErrors();

    return Offer::withoutGlobalScopes()->firstOrFail();
}

it('needs someone other than the drafter to approve', function () {
    $offer = draftedOffer($this);
    expect($offer->drafted_by)->toBe($this->manager->id);

    asStaff($this, $this->manager)->post("/offers/{$offer->id}/approve")->assertSessionHasErrors('offer');
    expect($offer->fresh()->status)->toBe('Pending approval');

    $props = asStaff($this, $this->manager)->get("/applications/{$this->app1->id}")->viewData('page')['props'];
    expect($props['offers'][0]['drafted_by_me'])->toBeTrue()->and($props['canDraftOffer'])->toBeFalse();

    asStaff($this, $this->principal)->post("/offers/{$offer->id}/approve")->assertSessionHasNoErrors();
    expect($offer->fresh()->status)->toBe('Draft')->and($offer->fresh()->approved_by)->toBe($this->principal->id);

    $history = OfferStatusHistory::withoutGlobalScopes()->orderBy('id')->get()->map(fn ($h) => [$h->from_status, $h->to_status, $h->user_id])->all();
    expect($history)->toBe([[null, 'Pending approval', $this->manager->id], ['Pending approval', 'Draft', $this->principal->id]]);

    asStaff($this, $this->principal)->post("/offers/{$offer->id}/approve")->assertSessionHasErrors('offer');
});

it('drafts only after approval, and only one open offer', function () {
    $early = applicationIn($this->school, 'Under Review');
    asStaff($this, $this->manager)->post("/applications/{$early->id}/offer")->assertSessionHasErrors('offer');
    expect(Offer::withoutGlobalScopes()->count())->toBe(0);

    draftedOffer($this);
    asStaff($this, $this->manager)->post("/applications/{$this->app1->id}/offer")->assertSessionHasErrors('offer');
    expect(Offer::withoutGlobalScopes()->count())->toBe(1);
});

it('refuses an officer and another school', function () {
    $offer = draftedOffer($this);
    $officer = staffIn($this->school, 'Admissions officer');
    asStaff($this, $officer)->post("/offers/{$offer->id}/approve")->assertForbidden();

    $other = makeSchool('bravo');
    $stranger = staffIn($other, 'Principal');
    $this->actingAs($stranger)->withSession(['school_id' => $other->id])->post("/offers/{$offer->id}/approve")->assertNotFound();
});
