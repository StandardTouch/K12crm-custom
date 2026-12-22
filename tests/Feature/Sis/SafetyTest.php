<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\EscalationContact;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\PickupPerson;
use App\Models\Sis\SafetyIncident;
use App\Models\Student;
use App\Services\Sis\Safety;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

/** Teacher of section one (student A), a nurse, a second nurse, a safeguarding lead, and alerts of each level on A. */
function s3Fixture(): array
{
    $school = s1School('safety', true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $sectionOne = s1Section($school, $year, 'A', $campus);
    $sectionTwo = s1Section($school, $year, 'B', $campus);
    $teacher = staffIn($school, 'Teacher', 'teacher-s3@'.$school->slug.'.test');
    $since = Carbon::today()->subMonth()->toDateString();
    [$familyA] = s1Family($school, 'Safe', '0521111111');
    [$familyB] = s1Family($school, 'Other', '0522222222');
    $a = s1Child($school, $familyA, 'Amal', 'Safe');
    $b = s1Child($school, $familyB, 'Bilal', 'Other');
    inSchool($school, function () use ($teacher, $sectionOne, $sectionTwo, $since, $a, $b) {
        StaffAssignment::create(['user_id' => $teacher->id, 'section_id' => $sectionOne->id, 'role' => 'teacher', 'starts_on' => $since]);
        foreach ([[$a, $sectionOne], [$b, $sectionTwo]] as [$student, $section]) {
            $enrollment = Enrollment::create(['student_id' => $student->id, 'academic_year_id' => $section->academic_year_id,
                'campus_id' => $section->campus_id, 'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => $since, 'source' => 'direct']);
            SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => $since]);
        }
    });
    $fx = ['school' => $school, 'campus' => $campus, 'teacher' => $teacher, 'a' => $a, 'b' => $b];
    $nurse = staffIn($school, 'Nurse', 'nurse-s3@'.$school->slug.'.test');
    $otherNurse = staffIn($school, 'Nurse', 'nurse2-s3@'.$school->slug.'.test');
    $lead = staffIn($school, 'Safeguarding lead', 'lead-s3@'.$school->slug.'.test');
    $a = $fx['a'];
    inSchool($school, function () use ($a, $nurse) {
        Safety::addAlert($a, ['severity' => 'high', 'condition' => 'Peanut allergy', 'instructions_en' => 'Use the auto-injector', 'visible_to' => 'all_staff', 'medication' => 'Adrenaline'], $nurse);
        Safety::addAlert($a, ['severity' => 'medium', 'condition' => 'Asthma', 'visible_to' => 'teachers'], $nurse);
        Safety::addAlert($a, ['severity' => 'critical', 'condition' => 'Epilepsy history', 'visible_to' => 'medical_only'], $nurse);
    });

    return $fx + compact('nurse', 'otherNurse', 'lead');
}

function s3Get(array $fx, $who, string $path)
{
    return test()->actingAs($who)->withSession(['school_id' => $fx['school']->id])->get($path);
}

it('shows a teacher only the all-staff and teacher alerts of their own student', function () {
    $fx = s3Fixture();
    $conditions = inSchool($fx['school'], fn () => Safety::alertsFor($fx['teacher'], $fx['a'])->pluck('condition')->all());
    expect($conditions)->toEqualCanonicalizing(['Peanut allergy', 'Asthma']);

    s3Get($fx, $fx['teacher'], '/sis/safety?student='.$fx['a']->id)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('detail.alerts', fn ($alerts) => count($alerts) === 2)
            ->where('detail.incidents', null));
});

it('lets the nurse see every medical alert, including medical-only ones, on any student', function () {
    $fx = s3Fixture();
    s3Get($fx, $fx['nurse'], '/sis/safety?student='.$fx['b']->id)->assertOk();
    s3Get($fx, $fx['nurse'], '/sis/safety?student='.$fx['a']->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('detail.alerts', fn ($alerts) => count($alerts) === 3));

    // The student header badges follow the same rules.
    s3Get($fx, $fx['nurse'], '/sis/students/'.$fx['a']->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('student.alerts', fn ($a) => count($a) === 3));
    s3Get($fx, $fx['teacher'], '/sis/students/'.$fx['a']->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('student.alerts', fn ($a) => count($a) === 2));
});

it('refuses a teacher the power to add or resolve alerts', function () {
    $fx = s3Fixture();
    $this->actingAs($fx['teacher'])->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/safety/alerts', ['student_id' => $fx['a']->id, 'severity' => 'low', 'condition' => 'x', 'visible_to' => 'all_staff'])
        ->assertForbidden();
});

it('keeps the incident log to safety and safeguarding staff, and hides restricted entries from other nurses', function () {
    $fx = s3Fixture();
    $this->actingAs($fx['nurse'])->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/safety/incidents', ['student_id' => $fx['a']->id, 'occurred_at' => '2026-12-10 09:30', 'type' => 'injury',
            'description' => 'Scraped knee at break', 'actions' => 'Cleaned and plaster', 'restricted' => 0])->assertSessionHasNoErrors();
    $this->actingAs($fx['nurse'])->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/safety/incidents', ['student_id' => $fx['a']->id, 'occurred_at' => '2026-12-11 10:00', 'type' => 'safeguarding',
            'description' => 'Confidential concern', 'restricted' => 0])->assertSessionHasNoErrors();

    inSchool($fx['school'], function () {
        expect(SafetyIncident::where('type', 'safeguarding')->firstOrFail()->restricted)->toBeTrue();
    });

    // Teacher: no incident log at all.
    s3Get($fx, $fx['teacher'], '/sis/safety?student='.$fx['a']->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('detail.incidents', null));

    // Another nurse (sis_safety.edit) sees the open entry only.
    s3Get($fx, $fx['otherNurse'], '/sis/safety?student='.$fx['a']->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('detail.incidents', fn ($i) => count($i) === 1 && $i[0]['description'] === 'Scraped knee at break'));

    // Safeguarding lead sees both.
    s3Get($fx, $fx['lead'], '/sis/safety?student='.$fx['a']->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('detail.incidents', fn ($i) => count($i) === 2));
});

it('masks pickup ID numbers and shows validity for today', function () {
    $fx = s3Fixture();
    $this->actingAs($fx['nurse'])->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/safety/pickup', ['student_id' => $fx['a']->id, 'name' => 'Khalid Uncle', 'relation' => 'Uncle',
            'id_number' => '784198712345678', 'valid_from' => '2019-01-01', 'valid_to' => '2020-12-31'])->assertSessionHasNoErrors();

    $raw = inSchool($fx['school'], fn () => PickupPerson::where('name', 'Khalid Uncle')->firstOrFail()->getRawOriginal('id_number'));
    expect($raw)->not->toContain('784198712345678');

    $this->actingAs($fx['nurse'])->withSession(['school_id' => $fx['school']->id])
        ->get('/sis/safety?student='.$fx['a']->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('detail.pickup', fn ($p) => count($p) === 1
            && $p[0]['idMasked'] === '…5678' && $p[0]['validToday'] === false));
});

it('resolves an alert so it no longer shows', function () {
    $fx = s3Fixture();
    $alert = inSchool($fx['school'], fn () => MedicalAlert::get()->firstWhere('condition', 'Asthma'));
    expect($alert)->not->toBeNull();
    $this->actingAs($fx['nurse'])->withSession(['school_id' => $fx['school']->id])
        ->post("/sis/safety/alerts/{$alert->id}/resolve")->assertSessionHasNoErrors();
    inSchool($fx['school'], fn () => expect(Safety::alertsFor($fx['teacher'], $fx['a'])->pluck('condition')->all())->toBe(['Peanut allergy']));
});

it('lists escalation contacts for a campus with the whole-school ones', function () {
    $fx = s3Fixture();
    inSchool($fx['school'], function () use ($fx) {
        EscalationContact::create(['school_id' => $fx['school']->id, 'campus_id' => $fx['campus'], 'type' => 'medical', 'name' => 'Clinic on site', 'phone' => '0501']);
        EscalationContact::create(['school_id' => $fx['school']->id, 'campus_id' => null, 'type' => 'fire', 'name' => 'Facilities desk', 'phone' => '0502']);
        expect(Safety::contacts($fx['campus'])->pluck('name')->sort()->values()->all())->toBe(['Clinic on site', 'Facilities desk']);
    });
});

it('adds a contact through the page and refuses it for a teacher', function () {
    $fx = s3Fixture();
    $this->actingAs($fx['nurse'])->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/safety/contacts', ['type' => 'medical', 'name' => 'Nurse on duty', 'phone' => '0503', 'campus_id' => $fx['campus']])
        ->assertSessionHasNoErrors();
    $this->actingAs($fx['teacher'])->withSession(['school_id' => $fx['school']->id])
        ->post('/sis/safety/contacts', ['type' => 'fire', 'name' => 'Nope'])->assertForbidden();
});

it('keeps a safety-only update out of a student the teacher cannot see', function () {
    $fx = s3Fixture();
    $this->actingAs($fx['teacher'])->withSession(['school_id' => $fx['school']->id])
        ->get('/sis/safety?student='.$fx['b']->id)->assertNotFound();
});
