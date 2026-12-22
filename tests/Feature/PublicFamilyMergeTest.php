<?php

use App\Models\Family;
use App\Models\Inquiry;
use App\Services\Inquiries;
use App\Support\Tenant;

beforeEach(function () {
    Tenant::set(makeSchool('merge'));
    $this->family = Family::create(['name' => 'Real parent', 'primary_phone' => '+971501112222', 'primary_email' => 'real@example.test']);
    $this->submit = fn (array $data, string $source = 'website', ?int $userId = null) => Inquiries::create($data + [
        'parent_name' => 'P', 'child_name' => 'Child '.uniqid(), 'phone' => '+971501112222',
    ], $source, $userId, ['silent' => true])['inquiry'];
});

it('joins the family on either the phone or the email', function (array $data, string $source) {
    expect(($this->submit)($data, $source)->family_id)->toBe($this->family->id)
        ->and(Family::count())->toBe(1);
})->with([
    [['email' => null], 'website'],
    [['email' => 'other@example.test'], 'website'],
    [['phone' => '+971509999999', 'email' => 'REAL@example.test'], 'website'],
    [[], 'whatsapp'],
]);

it('starts a new family when neither matches', function () {
    expect(($this->submit)(['phone' => '+971509999999', 'email' => 'new@example.test'])->family_id)->not->toBe($this->family->id);
});

it('gives a different email no parent login in the matched family', function () {
    $inquiry = ($this->submit)(['email' => 'stranger@example.test']);
    \App\Services\Guardians::ensureForInquiry($inquiry);

    expect(\App\Models\Guardian::where('family_id', $this->family->id)->where('email', 'stranger@example.test')->exists())->toBeFalse();
});
