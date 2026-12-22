<?php

use App\Models\Activity;
use App\Models\Family;
use App\Models\Inquiry;
use App\Services\LeadIntake;
use App\Support\Phone;

function omanSchool(string $slug = 'muscat')
{
    $school = makeSchool($slug);
    $school->update(['country' => 'OM', 'currency' => 'OMR', 'timezone' => 'Asia/Muscat']);

    return $school->fresh();
}

it('normalises numbers with the school country', function (?string $raw, ?string $country, ?string $expected) {
    expect(Phone::normalise($raw, $country))->toBe($expected);
})->with([
    ['050 123 4567', 'AE', '+971501234567'],
    ['0501234567', 'SA', '+966501234567'],
    ['9123 4567', 'OM', '+96891234567'],
    ['5512 3456', 'QA', '+97455123456'],
    ['3612 3456', 'BH', '+97336123456'],
    ['6000 1234', 'KW', '+96560001234'],
    ['04 123 4567', 'AE', '+97141234567'],
    ['+968 9123 4567', 'AE', '+96891234567'],
    ['0096891234567', 'SA', '+96891234567'],
    ['96891234567', 'AE', '+96891234567'],
    ['971501112233', 'OM', '+971501112233'],
    ['919876543210', 'OM', '+919876543210'],
    ['12', 'OM', null],
    ['0501234567', null, null],
    [null, 'AE', null],
]);

it('tells mobiles from landlines', function () {
    expect(Phone::isMobile('+96891234567'))->toBeTrue()->and(Phone::isMobile('+96824123456'))->toBeFalse();
});

it('stores a lead in an Omani school with the Omani code', function () {
    $school = omanSchool();
    $result = inSchool($school, fn () => LeadIntake::create(['parent_name' => 'P', 'child_name' => 'C', 'phone' => '9123 4567'], 'call'));

    expect($result['inquiry']->phone)->toBe('+96891234567');
});

it('previews imported numbers normalised and rejects ones that do not fit', function () {
    Storage::fake('local');
    $school = omanSchool();
    $officer = staffIn($school, 'Admissions officer');
    $id = '11111111-1111-1111-1111-111111111111';
    Storage::disk('local')->put("imports/{$school->id}/{$id}.csv", "parent_name,child_name,phone,email\nA,One,9123 4567,\nB,Two,123,b@example.test\n");

    $this->actingAs($officer)->withSession(['school_id' => $school->id])->get("/inquiries/import/{$id}")
        ->assertInertia(fn ($page) => $page
            ->where('preview.rows.0.phone', '+96891234567')
            ->where('preview.rows.1.status', 'Rejected')
            ->where('preview.rows.1.reason', __('country_pack.import_phone_invalid')));
});

it('normalises the staff and public forms with the chosen country', function () {
    $school = omanSchool();
    $officer = staffIn($school, 'Admissions officer');
    $as = fn () => $this->actingAs($officer)->withSession(['school_id' => $school->id]);
    $payload = ['parent_name' => 'P', 'source' => 'walk-in', 'child_name' => 'A', 'phone' => '9123 4567', 'phone_country' => 'OM'];

    $as()->post('/inquiries', $payload)->assertSessionHasNoErrors();
    $as()->post('/inquiries', ['child_name' => 'B', 'phone' => '050 123 4567', 'phone_country' => 'AE'] + $payload)->assertSessionHasNoErrors();
    expect(Inquiry::withoutGlobalScopes()->orderBy('id')->pluck('phone')->all())->toBe(['+96891234567', '+971501234567']);

    $as()->post('/inquiries', ['child_name' => 'C', 'phone' => 'abc12'] + $payload)->assertSessionHasErrors('phone');
    expect(Inquiry::withoutGlobalScopes()->count())->toBe(2);

    $this->post("/s/{$school->slug}/apply", ['parent_name' => 'Q', 'child_name' => 'D', 'phone' => '9222 3333', 'phone_country' => 'OM', 'consent' => '1'])
        ->assertSessionHasNoErrors();
    expect(Inquiry::withoutGlobalScopes()->where('child_name', 'D')->value('phone'))->toBe('+96892223333');
});

it('backfills wrong numbers once', function () {
    $ae = makeSchool('dubai');
    $om = omanSchool();
    $inquiry = inquiryIn($ae);
    $inquiry->forceFill(['phone' => '+966501234567'])->saveQuietly();
    $family = inSchool($om, fn () => Family::create(['name' => 'F', 'primary_phone' => '+91234567']));
    $notes = fn () => Activity::withoutGlobalScopes()->where('body', __('country_pack.backfill_phone_note'))->count();
    $phones = fn () => [
        Inquiry::withoutGlobalScopes()->find($inquiry->id)->phone,
        Family::withoutGlobalScopes()->find($family->id)->primary_phone,
    ];

    $this->artisan('country-pack:backfill')->assertSuccessful();
    expect($phones())->toBe(['+966501234567', '+91234567']);

    $this->artisan('country-pack:backfill', ['--apply' => true])->assertSuccessful();
    $this->artisan('country-pack:backfill', ['--apply' => true])->assertSuccessful();
    // The UAE number with a Saudi prefix is left alone until someone asks for it.
    expect($phones())->toBe(['+966501234567', '+96891234567'])->and($notes())->toBe(0);

    $this->artisan('country-pack:backfill', ['--apply' => true, '--fix-ae-mobiles' => true])->assertSuccessful();
    expect($phones())->toBe(['+971501234567', '+96891234567'])->and($notes())->toBe(1);
});

it('runs the data migration with a stale config cache', function () {
    config(['countries' => null]);

    (require database_path('migrations/2026_12_26_000002_backfill_country_pack_data.php'))->up();

    expect(config('countries.OM'))->not->toBeNull();
});
