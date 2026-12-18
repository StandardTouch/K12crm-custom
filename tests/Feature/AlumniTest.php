<?php

use App\Models\Alumnus;
use App\Models\ReenrolmentRecord;
use App\Services\Reenrolment;
use App\Support\Tenant;

it('adds a leaver to alumni without contact consent', function () {
    $school = makeSchool('alumni-leave');
    [$family] = familyIn($school, 'Alpha');
    Tenant::set($school);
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
