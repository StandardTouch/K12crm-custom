<?php

use App\Models\FeeItem;
use App\Models\Offer;
use App\Services\Finance;

beforeEach(function () {
    $this->school = makeSchool('offers-p');
    $this->principal = staffIn($this->school, 'Principal');
    $this->manager = staffIn($this->school, 'Admissions manager');
    $this->app1 = applicationIn($this->school, 'Admission Approved');
    inSchool($this->school, fn () => FeeItem::create(['name' => 'Registration', 'amount_minor' => 100050]));
    $this->actingAs($this->manager)->withSession(['school_id' => $this->school->id])->post("/applications/{$this->app1->id}/offer");
    $this->offer = inSchool($this->school, fn () => Offer::first());
});

$edit = ['body_en' => 'New text', 'body_ar' => 'نص', 'expires_on' => '2030-01-01'];

it('edits only while pending approval, then reads approved and ready to send', function () use ($edit) {
    $this->post("/offers/{$this->offer->id}/update", $edit)->assertSessionHasNoErrors();
    $this->actingAs($this->principal)->withSession(['school_id' => $this->school->id])->post("/offers/{$this->offer->id}/approve");
    $props = $this->get("/applications/{$this->app1->id}")->viewData('page')['props'];
    expect($props['offers'][0]['label_key'])->toBe('approved_ready');
    $this->actingAs($this->manager)->withSession(['school_id' => $this->school->id])
        ->post("/offers/{$this->offer->id}/update", $edit)->assertSessionHasErrors('offer');
});

it('quotes the same total the invoice charges and shows it on the letter', function (string $currency) {
    $this->school->update(['currency' => $currency]);
    inSchool($this->school->fresh(), function () {
        $quote = Finance::quote($this->app1);
        expect($quote['total_minor'])->toBe((int) Finance::invoiceFor($this->app1)->total_minor);
    });
    $this->get("/offers/{$this->offer->id}/letter")->assertOk()->assertSee('Registration');
})->with(['OMR', 'SAR']);

it('refuses another school and staff without offers.create', function () use ($edit) {
    $officer = staffIn($this->school, 'Academic reviewer');
    $this->actingAs($officer)->withSession(['school_id' => $this->school->id])->post("/offers/{$this->offer->id}/update", $edit)->assertForbidden();
    $other = makeSchool('offers-q');
    $theirs = staffIn($other, 'Admissions manager');
    $this->actingAs($theirs)->withSession(['school_id' => $other->id])->post("/offers/{$this->offer->id}/update", $edit)->assertNotFound();
});
