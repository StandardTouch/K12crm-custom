<?php

use App\Models\ApplicationStatusHistory;
use App\Models\Guardian;
use App\Models\Offer;
use App\Models\OfferStatusHistory;
use App\Models\SeatCapacity;
use App\Models\SeatReservation;
use App\Services\Offers;
use App\Services\Seats;

beforeEach(function () {
    $this->school = makeSchool('alpha');
    $this->app1 = applicationIn($this->school, 'Offer Sent');
    $this->guardian = inSchool($this->school, fn () => Guardian::where('family_id', $this->app1->family_id)->first());
});

function expiringOffer($test, $expires): Offer
{
    return inSchool($test->school, fn () => Offer::create([
        'application_id' => $test->app1->id, 'status' => 'Sent', 'body_en' => 'Offer', 'body_ar' => 'عرض', 'expires_on' => $expires, 'sent_at' => now(),
    ]));
}

it('refuses acceptance after the deadline and closes the application', function () {
    $offer = expiringOffer($this, now()->subDay());

    $this->actingAs($this->guardian, 'parent')->post("/parent/offers/{$offer->id}/respond", ['decision' => 'accept'])
        ->assertSessionHasErrors('offer');

    expect($offer->fresh()->status)->toBe('Expired')->and($this->app1->fresh()->stage)->toBe('Closed')
        ->and(ApplicationStatusHistory::withoutGlobalScopes()->where('to_stage', 'Closed')->value('user_id'))->toBeNull()
        ->and(OfferStatusHistory::withoutGlobalScopes()->where('from_status', 'Sent')->value('to_status'))->toBe('Expired');
});

it('shows the parent the deadline', function () {
    expiringOffer($this, now()->addDays(5));

    $props = $this->actingAs($this->guardian, 'parent')->get('/parent')->viewData('page')['props'];
    $offer = collect($props['children'])->flatMap(fn ($c) => $c['applications'])->flatMap(fn ($a) => $a['offers'])->first();

    expect($offer['expires_label'])->not->toBeNull()->and($offer['days_left'])->toBe(5);
});

it('closes expired offers once and frees the seat', function () {
    expiringOffer($this, now()->subDay());
    inSchool($this->school, function () {
        SeatCapacity::create(['campus_id' => $this->app1->campus_id, 'grade_id' => $this->app1->grade_id, 'academic_year' => 2027, 'max_seats' => 1, 'enrolled' => 0]);
        Seats::reserve($this->app1);

        expect(Offers::expireDue())->toBe(1)->and(Offers::expireDue())->toBe(0)
            ->and($this->app1->fresh()->stage)->toBe('Closed')
            ->and(SeatReservation::first()->status)->toBe('Released');
    });
});

it('does not accept an offer on a withdrawn application, or from another family', function () {
    $offer = expiringOffer($this, now()->addDays(5));
    inSchool($this->school, fn () => $this->app1->update(['stage' => 'Withdrawn']));

    $this->actingAs($this->guardian, 'parent')->post("/parent/offers/{$offer->id}/respond", ['decision' => 'accept'])
        ->assertSessionHasErrors('offer');

    [, $stranger] = familyIn($this->school, 'Other');
    $this->actingAs($stranger, 'parent')->post("/parent/offers/{$offer->id}/respond", ['decision' => 'accept'])->assertNotFound();
});
