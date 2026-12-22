<?php

use App\Models\Invoice;
use App\Models\Offer;
use App\Services\Finance;
use App\Support\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;

afterEach(fn () => Tenant::clear());

it('returns the same fee invoice twice, and the database refuses a second one', function () {
    $f = ledgerFixture('fee-once');
    Tenant::set($f->school);
    $first = Finance::invoiceFor($f->app);

    expect(Finance::invoiceFor($f->app)->id)->toBe($first->id)
        ->and(fn () => Invoice::create(['application_id' => $f->app->id, 'kind' => 'fee', 'number' => 'INV-DUP', 'currency' => 'AED',
            'subtotal_minor' => 1, 'vat_minor' => 0, 'total_minor' => 1, 'status' => 'Unpaid']))->toThrow(UniqueConstraintViolationException::class);
});

it('gives staff an error the second time, and acceptance adds no second invoice', function () {
    $f = ledgerFixture('fee-staff');
    $staff = $this->actingAs($f->admin)->withSession($f->session);
    $staff->post("/applications/{$f->app->id}/invoice")->assertSessionHas('success');
    $staff->post("/applications/{$f->app->id}/invoice")->assertSessionHas('error');

    $offer = inSchool($f->school, fn () => Offer::create(['application_id' => $f->app->id, 'status' => 'Sent', 'body_en' => 'x', 'body_ar' => 'y']));
    $this->actingAs($f->guardian, 'parent')->withSession($f->session)->post('/parent/offers/'.$offer->id.'/respond', ['decision' => 'accept']);

    expect(inSchool($f->school, fn () => Invoice::count()))->toBe(1);
});

it('creates no zero-value invoice without fee items', function () {
    $f = ledgerFixture('fee-none', 0);
    Tenant::set($f->school);

    expect(Finance::invoiceFor($f->app))->toBeNull()->and(Invoice::count())->toBe(0);
});

it('returns 404 for another school application', function () {
    $f = ledgerFixture('fee-a');
    $other = ledgerFixture('fee-b');

    $this->actingAs($other->admin)->withSession($other->session)->post("/applications/{$f->app->id}/invoice")->assertNotFound();
});
