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

it('keeps a stranger with a parent phone number out of the family', function (?string $email, string $source) {
    $inquiry = ($this->submit)(['email' => $email], $source);

    expect($inquiry->family_id)->not->toBe($this->family->id)
        ->and(\App\Services\Guardians::ensureForInquiry($inquiry)?->family_id)->not->toBe($this->family->id);
})->with([
    ['stranger@example.test', 'website'], [null, 'website'], ['stranger@example.test', 'open day'], [null, 'google-lead-form'],
]);

it('keeps a stranger out of a family that has a phone and no email', function () {
    $this->family->update(['primary_email' => null]);

    expect(($this->submit)(['email' => 'stranger@example.test'])->family_id)->not->toBe($this->family->id);
});

it('puts a sibling in the same family when phone and email both match', function () {
    expect(($this->submit)(['email' => 'REAL@example.test'])->family_id)->toBe($this->family->id)
        ->and(Family::count())->toBe(1);
});

it('keeps matching on phone for staff entry and carrier numbers', function () {
    $school = Tenant::school();
    $staff = staffIn($school, 'Admissions officer');
    Tenant::set($school);

    expect(($this->submit)([], 'walk-in', $staff->id)->family_id)->toBe($this->family->id)
        ->and(($this->submit)([], 'whatsapp')->family_id)->toBe($this->family->id)
        ->and(Inquiry::count())->toBe(2);
});
