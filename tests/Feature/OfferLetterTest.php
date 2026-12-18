<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Offer;
use App\Models\Student;
use App\Support\Tenant;

it('prints a bilingual offer letter for staff, with Arabic set right to left', function () {
    $school = makeSchool('letter');
    [$family] = familyIn($school, 'Alpha');
    $staff = staffIn($school, 'Admissions manager');
    Tenant::set($school);
    $student = Student::where('family_id', $family->id)->first();
    $app = Application::create(['ref_no' => 'APP-L1', 'student_id' => $student->id, 'family_id' => $family->id, 'campus_id' => Campus::first()->id,
        'grade_id' => Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Offer Sent']);
    $offer = Offer::create(['application_id' => $app->id, 'status' => 'Sent', 'body_en' => 'We are pleased to offer a place.', 'body_ar' => 'يسرّنا أن نعرض مقعداً.', 'expires_on' => '2027-01-31']);

    $this->actingAs($staff)->withSession(['school_id' => $school->id])->get('/offers/'.$offer->id.'/letter')
        ->assertOk()
        ->assertSee('We are pleased to offer a place.', false)
        ->assertSee('يسرّنا', false)
        ->assertSee('class="block ar"', false);
});

it('refuses the letter to a staff member who cannot view applications', function () {
    $school = makeSchool('letter-perm');
    [$family] = familyIn($school, 'Alpha');
    $staff = staffIn($school, 'Marketing manager');
    Tenant::set($school);
    $student = Student::where('family_id', $family->id)->first();
    $app = Application::create(['ref_no' => 'APP-L2', 'student_id' => $student->id, 'family_id' => $family->id, 'campus_id' => Campus::first()->id,
        'grade_id' => Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Offer Sent']);
    $offer = Offer::create(['application_id' => $app->id, 'status' => 'Sent', 'body_en' => 'x', 'body_ar' => 'y']);

    $this->actingAs($staff)->withSession(['school_id' => $school->id])->get('/offers/'.$offer->id.'/letter')->assertForbidden();
});
