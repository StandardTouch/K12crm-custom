<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Family;
use App\Models\Guardian;
use App\Models\Sis\AuditLog;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Services\Sis\Families;
use App\Services\Sis\SisRuleException;
use Inertia\Testing\AssertableInertia;

/** One family with two children, one guardian with a login, and a registrar. SIS on. */
function s2FamilyFixture(string $slug = 'fam', bool $sisOn = true): array
{
    $school = s1School($slug, $sisOn);
    s1Year($school);
    $campus = s1MainCampus($school);
    $registrar = staffIn($school, 'Registrar', "reg-{$slug}@{$slug}.test");
    [$family, $guardian] = s1Family($school, 'Household '.$slug, '0530000'.random_int(100, 999));
    $older = s1Child($school, $family, 'Omar', 'Household');
    $younger = s1Child($school, $family, 'Nour', 'Household');

    return compact('school', 'campus', 'registrar', 'family', 'guardian', 'older', 'younger');
}

it('limits a parent to the children they may see, and not the restricted sibling', function () {
    $fx = s2FamilyFixture('famone');
    inSchool($fx['school'], function () use ($fx) {
        // Guardian may see Omar. Nour is restricted for this guardian.
        StudentGuardian::create(['school_id' => $fx['school']->id, 'student_id' => $fx['older']->id, 'guardian_id' => $fx['guardian']->id, 'can_view' => true]);
        StudentGuardian::create(['school_id' => $fx['school']->id, 'student_id' => $fx['younger']->id, 'guardian_id' => $fx['guardian']->id, 'can_view' => true, 'restricted' => true, 'restricted_reason' => 'Court order']);
    });

    $this->actingAs($fx['guardian'], 'parent')->get('/parent')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('children', 1)->where('children.0.name', 'Omar Household'));

    $this->actingAs($fx['guardian'], 'parent')->get('/parent/children/'.$fx['older']->id.'/apply')->assertOk();
    $this->actingAs($fx['guardian'], 'parent')->get('/parent/children/'.$fx['younger']->id.'/apply')->assertNotFound();
});

it('falls back to the whole family for a child with no link rows, and ignores links with SIS off', function () {
    $fx = s2FamilyFixture('famtwo');
    inSchool($fx['school'], function () use ($fx) {
        StudentGuardian::create(['school_id' => $fx['school']->id, 'student_id' => $fx['older']->id, 'guardian_id' => $fx['guardian']->id, 'can_view' => false]);
    });
    $this->actingAs($fx['guardian'], 'parent')->get('/parent/children/'.$fx['younger']->id.'/apply')->assertOk();
    $this->actingAs($fx['guardian'], 'parent')->get('/parent/children/'.$fx['older']->id.'/apply')->assertNotFound();

    $off = s2FamilyFixture('famoff', false);
    inSchool($off['school'], function () use ($off) {
        StudentGuardian::create(['school_id' => $off['school']->id, 'student_id' => $off['older']->id, 'guardian_id' => $off['guardian']->id, 'can_view' => false, 'restricted' => true]);
    });
    $this->actingAs($off['guardian'], 'parent')->get('/parent/children/'.$off['older']->id.'/apply')->assertOk();
});

it('sets rights per child, needs a reason for a restriction, and audits the change', function () {
    $fx = s2FamilyFixture('famthree');
    $url = "/sis/students/{$fx['older']->id}/guardians/{$fx['guardian']->id}/rights";
    $base = ['priority' => 1, 'can_view' => 1, 'can_pickup' => 1];

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post($url, $base + ['restricted' => 1, 'restricted_reason' => ''])->assertSessionHasErrors('restricted_reason');

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post($url, $base + ['is_emergency' => 1, 'restricted' => 1, 'restricted_reason' => 'Custody letter on file'])->assertSessionHasNoErrors();

    inSchool($fx['school'], function () use ($fx) {
        $link = StudentGuardian::where('student_id', $fx['older']->id)->where('guardian_id', $fx['guardian']->id)->firstOrFail();
        expect($link->restricted)->toBeTrue()
            ->and($link->is_emergency)->toBeTrue()
            ->and($link->can_pickup)->toBeTrue()
            ->and($link->restricted_reason)->toBe('Custody letter on file');
        $log = AuditLog::where('action', 'guardian.rights')->where('subject_id', $fx['older']->id)->latest('id')->firstOrFail();
        expect($log->after['restricted'])->toBeTrue();
    });
});

it('adds a new guardian to a child in the same family, with rights', function () {
    $fx = s2FamilyFixture('famfour');

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['older']->id}/guardians", [
            'mode' => 'new', 'name' => 'Aunt Huda', 'relationship' => 'Aunt', 'phone' => '0531112222',
        ])->assertSessionHasNoErrors();

    inSchool($fx['school'], function () use ($fx) {
        $aunt = Guardian::where('name', 'Aunt Huda')->firstOrFail();
        expect($aunt->family_id)->toBe($fx['family']->id);
        $link = StudentGuardian::where('student_id', $fx['older']->id)->where('guardian_id', $aunt->id)->firstOrFail();
        expect($link->can_view)->toBeTrue()->and($link->relationship)->toBe('Aunt');
    });
});

it('finds two guardians who share a phone across families, links one as the same person, and never merges students', function () {
    $school = s1School('dupe', true);
    s1Year($school);
    $registrar = staffIn($school, 'Registrar', 'reg-dupe@dupe.test');
    [$famA, $guardianA] = s1Family($school, 'Alpha Fam', '0540000111');
    [$famB, $guardianB] = s1Family($school, 'Beta Fam', '0540000111');
    $childA = s1Child($school, $famA, 'Sara', 'Alpha');
    $childB = s1Child($school, $famB, 'Yousef', 'Beta');

    inSchool($school, function () use ($guardianA, $guardianB) {
        $pairs = Families::duplicateCandidates();
        expect($pairs)->toHaveCount(1)
            ->and($pairs[0]['match'])->toBe('phone')
            ->and($pairs[0]['a']['familyId'])->not->toBe($pairs[0]['b']['familyId']);
    });

    $this->actingAs($registrar)->withSession(['school_id' => $school->id])
        ->get('/sis/families/duplicates')->assertOk();

    $this->actingAs($registrar)->withSession(['school_id' => $school->id])
        ->post('/sis/families/duplicates/same', [
            'guardian_id' => $guardianA->id, 'other_guardian_id' => $guardianB->id, 'student_id' => $childB->id,
        ])->assertSessionHasNoErrors();

    inSchool($school, function () use ($guardianA, $childB, $childA, $famA, $famB) {
        expect(StudentGuardian::where('student_id', $childB->id)->where('guardian_id', $guardianA->id)->exists())->toBeTrue()
            ->and(Student::count())->toBe(2)
            ->and(Family::count())->toBe(2)
            ->and(Student::find($childA->id)->family_id)->toBe($famA->id)
            ->and(Student::find($childB->id)->family_id)->toBe($famB->id);
        expect(Families::duplicateCandidates())->toHaveCount(0);
    });
});

it('remembers "different people" so the pair is not listed again', function () {
    $school = s1School('dupe2', true);
    s1Year($school);
    $registrar = staffIn($school, 'Registrar', 'reg-dupe2@dupe2.test');
    [, $a] = s1Family($school, 'Gamma Fam', '0550000222');
    [, $b] = s1Family($school, 'Delta Fam', '0550000222');

    inSchool($school, fn () => expect(Families::duplicateCandidates())->toHaveCount(1));

    $this->actingAs($registrar)->withSession(['school_id' => $school->id])
        ->post('/sis/families/duplicates/different', ['guardian_id' => $a->id, 'other_guardian_id' => $b->id])
        ->assertSessionHasNoErrors();

    inSchool($school, fn () => expect(Families::duplicateCandidates())->toHaveCount(0));
});

it('rejects a same-person link when the child is not in the other guardian family', function () {
    $fx = s2FamilyFixture('famfive');
    $school = $fx['school'];
    [$otherFamily, $otherGuardian] = s1Family($school, 'Stranger', '0560000333');
    $stranger = s1Child($school, $otherFamily, 'Lone', 'Stranger');

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $school->id])
        ->post('/sis/families/duplicates/same', [
            'guardian_id' => $fx['guardian']->id, 'other_guardian_id' => $otherGuardian->id, 'student_id' => $fx['older']->id,
        ])->assertSessionHasErrors('student_id');

    inSchool($school, function () use ($fx, $stranger) {
        expect(fn () => Families::markSamePerson($fx['guardian'], Guardian::where('family_id', $fx['family']->id)->firstOrFail(), $stranger, $fx['registrar']))
            ->toThrow(SisRuleException::class);
    });
});

it('turns on a preferred channel only when the family has that contact', function () {
    $fx = s2FamilyFixture('famsix');
    inSchool($fx['school'], fn () => Family::find($fx['family']->id)->update(['primary_phone' => null]));

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['older']->id}/family/channel", ['preferred_channel' => 'whatsapp'])
        ->assertSessionHasErrors('preferred_channel');

    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/students/{$fx['older']->id}/family/channel", ['preferred_channel' => 'email'])
        ->assertSessionHasNoErrors();

    inSchool($fx['school'], fn () => expect(Family::find($fx['family']->id)->preferred_channel)->toBe('email'));
});

it('shows the family tab with siblings to a registrar', function () {
    $fx = s2FamilyFixture('famseven');
    $this->actingAs($fx['registrar'])->withSession(['school_id' => $fx['school']->id])
        ->get("/sis/students/{$fx['older']->id}?tab=family")
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'family')
            ->where('slotData.siblings', fn ($s) => count($s) === 1 && $s[0]['name'] === 'Nour Household'));
});
