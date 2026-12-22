<?php

use App\Models\Offer;
use App\Models\OfferStatusHistory;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->manager = staffIn($this->school, 'Admissions manager');
});

function approvedOffer($test, $app): Offer
{
    return inSchool($test->school, fn () => Offer::create([
        'application_id' => $app->id, 'status' => 'Draft', 'approved_by' => $test->manager->id, 'body_en' => 'Offer', 'body_ar' => 'عرض', 'expires_on' => now()->addDays(14),
    ]));
}

it('does not mark an offer sent when the stage cannot move', function () {
    $app = applicationIn($this->school, 'Under Review');
    $offer = approvedOffer($this, $app);

    $this->actingAs($this->manager)->withSession(['school_id' => $this->school->id])
        ->post("/offers/{$offer->id}/send")->assertSessionHasErrors('offer');

    expect($offer->fresh()->status)->toBe('Draft')->and($offer->fresh()->sent_at)->toBeNull()
        ->and($app->fresh()->stage)->toBe('Under Review')
        ->and(OfferStatusHistory::withoutGlobalScopes()->count())->toBe(0);
});

it('sends an offer, then records a staff override as accepted', function () {
    $app = applicationIn($this->school, 'Admission Approved');
    $offer = approvedOffer($this, $app);
    $as = fn () => $this->actingAs($this->manager)->withSession(['school_id' => $this->school->id]);

    $as()->post("/offers/{$offer->id}/send")->assertSessionHasNoErrors();
    expect($offer->fresh()->status)->toBe('Sent')->and($app->fresh()->stage)->toBe('Offer Sent');

    $as()->post("/applications/{$app->id}/stage", ['stage' => 'Offer Accepted', 'reason' => 'Parent confirmed by phone'])->assertSessionHasNoErrors();
    expect($offer->fresh()->status)->toBe('Accepted')->and($offer->fresh()->responded_at)->not->toBeNull()
        ->and(OfferStatusHistory::withoutGlobalScopes()->orderBy('id')->pluck('to_status')->all())->toBe(['Sent', 'Accepted']);
});
