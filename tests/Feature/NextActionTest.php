<?php

use App\Models\Invoice;
use App\Models\Offer;
use App\Models\Review;
use App\Services\NextAction;

beforeEach(function () {
    $this->school = makeSchool('next');
    $this->principal = staffIn($this->school, 'Principal');
});

function nextKey($test, $app, $user = null): ?string
{
    return inSchool($test->school, function () use ($test, $app, $user) {
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($test->school->id);

        return NextAction::for($app->fresh(), $user ?? $test->principal)['key'] ?? null;
    });
}

it('picks one action per stage', function (string $stage, ?string $key) {
    expect(nextKey($this, applicationIn($this->school, $stage)))->toBe($key);
})->with([
    ['Application Started', 'submit'], ['Application Submitted', 'start_review'], ['Correction requested', 'await_family'],
    ['Assessment Scheduled', 'start_review'], ['Under Review', 'review'], ['Admission Approved', 'draft_offer'],
    ['Offer Sent', 'await_family'], ['Offer Accepted', 'enrol'], ['Registration Pending', 'enrol'], ['Enrolled', null], ['Rejected', null],
]);

it('follows the reviews, the offer and the invoices', function () {
    $app = applicationIn($this->school, 'Under Review');
    inSchool($this->school, fn () => Review::create(['application_id' => $app->id, 'reviewer_id' => $this->principal->id, 'scores' => [], 'total' => 0, 'recommendation' => 'Accept']));
    expect(nextKey($this, $app))->toBe('approve');

    $offered = applicationIn($this->school, 'Admission Approved');
    $offer = inSchool($this->school, fn () => Offer::create(['application_id' => $offered->id, 'status' => 'Pending approval', 'body_en' => 'x', 'body_ar' => 'x']));
    expect(nextKey($this, $offered))->toBe('approve_offer');
    inSchool($this->school, fn () => $offer->update(['status' => 'Draft', 'approved_by' => $this->principal->id]));
    expect(nextKey($this, $offered))->toBe('send_offer');

    $owing = applicationIn($this->school, 'Payment Pending');
    inSchool($this->school, fn () => Invoice::create(['application_id' => $owing->id, 'number' => 'INV-N1', 'currency' => 'AED', 'subtotal_minor' => 5, 'vat_minor' => 0, 'total_minor' => 5, 'status' => 'Unpaid']));
    expect(nextKey($this, $owing))->toBe('record_payment');
});

it('marks an action the user may not take', function () {
    $officer = staffIn($this->school, 'Admissions officer');
    $app = applicationIn($this->school, 'Registration Pending');
    inSchool($this->school, function () use ($officer, $app) {
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
        expect(NextAction::for($app, $officer->fresh())['allowed'])->toBeFalse();
    });
});
