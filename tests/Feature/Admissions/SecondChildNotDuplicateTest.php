<?php

use App\Models\Inquiry;
use App\Services\DuplicateMerge;
use App\Services\Inquiries;
use App\Services\LeadImport;

beforeEach(function () {
    $this->school = makeSchool('alpha');
});

function lead($school, array $data): array
{
    return inSchool($school, fn () => Inquiries::create(array_merge(['parent_name' => 'Parent', 'child_name' => 'Sara Ali', 'phone' => '0501111111', 'language' => 'en'], $data), 'website'));
}

function leadCount($school): int
{
    return inSchool($school, fn () => Inquiry::count());
}

it('keeps a sibling as a new lead in the same family', function () {
    // A public form only joins a family when both the phone and the email match.
    $first = lead($this->school, ['email' => 'parent@example.com']);
    $second = lead($this->school, ['child_name' => 'Omar Ali', 'email' => 'parent@example.com']);

    expect($second['duplicate'])->toBeFalse()
        ->and(leadCount($this->school))->toBe(2)
        ->and($second['inquiry']->family_id)->toBe($first['inquiry']->family_id);
});

it('treats the same child with other case and spacing as a duplicate', function () {
    lead($this->school, ['child_name' => 'Sara  Ali']);

    expect(lead($this->school, ['child_name' => 'sara ali'])['duplicate'])->toBeTrue()
        ->and(leadCount($this->school))->toBe(1);
});

it('treats different birth dates as different children, and ignores lost leads', function () {
    lead($this->school, ['child_dob' => '2018-01-01']);
    expect(lead($this->school, ['child_dob' => '2019-01-01'])['duplicate'])->toBeFalse();

    inSchool($this->school, fn () => Inquiry::query()->update(['status' => 'Lost']));
    expect(lead($this->school, ['child_dob' => '2018-01-01'])['duplicate'])->toBeFalse();
});

it('fills in the child name on a placeholder lead', function () {
    $first = lead($this->school, ['child_name' => Inquiry::UNKNOWN_CHILD]);
    $second = lead($this->school, ['child_name' => 'Omar Ali']);

    expect($second['duplicate'])->toBeTrue()
        ->and(inSchool($this->school, fn () => Inquiry::find($first['inquiry']->id))->child_name)->toBe('Omar Ali');
});

it('shares one family between siblings matched by email only', function () {
    $first = lead($this->school, ['phone' => null, 'email' => 'p@example.test']);
    $second = lead($this->school, ['phone' => null, 'email' => 'p@example.test', 'child_name' => 'Omar Ali']);

    expect($second['duplicate'])->toBeFalse()->and($second['inquiry']->family_id)->toBe($first['inquiry']->family_id);
});

it('counts a sibling row in a lead import as new', function () {
    lead($this->school, ['phone' => '+971501111111']);
    $path = tempnam(sys_get_temp_dir(), 'leads').'.csv';
    file_put_contents($path, "parent_name,child_name,phone\nParent,Omar Ali,+971501111111\n");

    $preview = inSchool($this->school, fn () => LeadImport::preview(LeadImport::store($path, $this->school->id), $this->school->id));

    expect($preview['counts']['New'])->toBe(1)->and($preview['counts']['Duplicate'])->toBe(0);
});

it('takes two children from the public form', function () {
    foreach (['Sara Ali', 'Omar Ali'] as $child) {
        $this->post('/s/alpha/apply', ['parent_name' => 'Parent', 'child_name' => $child, 'phone' => '0501111111', 'consent' => '1'])->assertRedirect();
    }

    expect(inSchool($this->school, fn () => Inquiry::pluck('ref_no')->unique()->count()))->toBe(2);
});

it('marks sibling pairs on the duplicates list', function () {
    lead($this->school, []);
    lead($this->school, ['child_name' => 'Omar Ali']);
    expect(inSchool($this->school, fn () => DuplicateMerge::pairs())[0]['different_child'])->toBeTrue();

    inSchool($this->school, fn () => Inquiry::query()->update(['child_name' => 'Sara Ali']));
    expect(inSchool($this->school, fn () => DuplicateMerge::pairs())[0]['different_child'])->toBeFalse();
});
