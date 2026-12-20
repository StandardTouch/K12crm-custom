<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\School;
use App\Models\Sis\BehaviourRecord;
use App\Models\Sis\House;
use App\Models\Sis\HousePoint;
use App\Models\Sis\JournalEntry;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\PickupPerson;
use App\Models\Sis\StudentAccount;
use App\Models\Sis\SupportPlan;
use App\Services\Sis\SisDemo;
use App\Services\Sis\StudentPortal;

function peopleCounts(School $school): array
{
    return inSchool($school, fn () => [
        'alerts' => MedicalAlert::count(),
        'pickup' => PickupPerson::count(),
        'behaviour' => BehaviourRecord::count(),
        'plans' => SupportPlan::count(),
        'houses' => House::count(),
        'points' => HousePoint::count(),
        'accounts' => StudentAccount::count(),
        'journal' => JournalEntry::count(),
    ]);
}

it('loads the people demo once: alerts, pickup, behaviour, plan, houses, logins and one journal entry', function () {
    $school = s1School('people-demo', true);
    $school->forceFill(['is_demo' => true])->save();
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $grade = inSchool($school, fn () => \App\Models\Grade::firstOrCreate(['name' => 'Grade 6'], ['sort_order' => 6, 'min_age' => 11, 'max_age' => 12]));
    $section = s1Section($school, $year, 'Demo', $campus, $grade->id);
    [$family] = s1Family($school, 'Demo', '0501111111');
    foreach (['Layla', 'Yousef', 'Mariam'] as $i => $first) {
        $student = s1Child($school, $family, $first, 'Demo', '2014-0'.($i + 1).'-10');
        inSchool($school, function () use ($student, $section) {
            $enrollment = \App\Models\Sis\Enrollment::create(['student_id' => $student->id, 'academic_year_id' => $section->academic_year_id,
                'campus_id' => $section->campus_id, 'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => now()->subMonth()->toDateString(), 'source' => 'direct']);
            \App\Models\Sis\SectionPlacement::create(['enrollment_id' => $enrollment->id, 'student_id' => $student->id, 'section_id' => $section->id, 'starts_on' => now()->subMonth()->toDateString()]);
        });
    }
    staffIn($school, 'Registrar', 'registrar-people@'.$school->slug.'.test');

    SisDemo::load($school);
    $first = peopleCounts($school);
    SisDemo::load($school);
    $second = peopleCounts($school);

    expect($first['alerts'])->toBeGreaterThanOrEqual(2)
        ->and($first['pickup'])->toBe(1)
        ->and($first['behaviour'])->toBe(1)
        ->and($first['plans'])->toBe(1)
        ->and($first['houses'])->toBe(3)
        ->and($first['points'])->toBe(3)
        ->and($first['journal'])->toBe(1)
        ->and($second)->toBe($first);

    // Every Grade 6+ student has a login with the demo password.
    $account = inSchool($school, fn () => StudentAccount::first());
    expect($account)->not->toBeNull();
    expect(StudentPortal::attempt($school->slug, $account->username, 'demo1234'))->not->toBeNull();
});
