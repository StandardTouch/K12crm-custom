<?php

use App\Models\Alumnus;
use App\Models\ReenrolmentRecord;
use App\Services\Reenrolment;
use App\Support\Tenant;

it('adds a leaver to alumni without contact consent', function () {
    $school = makeSchool('alumni-leave');
    [$family] = familyIn($school, 'Alpha');
    Tenant::set($school);
    App\Models\Application::create([
        'ref_no' => 'APP-AL-1', 'student_id' => App\Models\Student::where('family_id', $family->id)->value('id'), 'family_id' => $family->id,
        'campus_id' => App\Models\Campus::first()->id, 'grade_id' => App\Models\Grade::first()->id, 'academic_year' => 2026, 'stage' => 'Enrolled',
    ]);
    $cycle = Reenrolment::openCycle(2027, null, null, 0);
    $record = $cycle->records()->where('family_id', $family->id)->first();
    Reenrolment::notReturning($record, 'Moving');
    $admin = staffIn($school, 'School administrator');
    Tenant::set($school);

    $this->actingAs($admin)->withSession(['school_id' => $school->id])->post('/alumni/from-leaver/'.$record->id)->assertRedirect();

    $a = Alumnus::first();
    expect($a)->not->toBeNull()->and($a->contact_consent)->toBeFalse()->and($a->leaving_year)->toBe(2026);
});

it('stops a staff member without alumni permission', function () {
    $school = makeSchool('alumni-perm');
    $staff = staffIn($school, 'Finance officer');
    Tenant::set($school);
    Tenant::clear();

    $this->actingAs($staff)->get('/s/alumni-perm/alumni')->assertForbidden();
});
