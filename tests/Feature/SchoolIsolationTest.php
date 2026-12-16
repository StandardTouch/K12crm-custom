<?php

use App\Models\Application;
use App\Models\Inquiry;
use App\Models\School;
use App\Support\Tenant;

it('stops a user of school A from opening school B inquiries', function () {
    $a = makeSchool('alpha');
    $b = makeSchool('bravo');
    $userA = staffIn($a, 'Admissions manager');
    $inqB = inquiryIn($b);

    // Staff session on school A.
    $response = $this->actingAs($userA)->withSession(['school_id' => $a->id])->get('/inquiries/'.$inqB->id);

    $response->assertNotFound();
});

it('stops a user of school A from opening school B applications', function () {
    $a = makeSchool('alpha');
    $b = makeSchool('bravo');
    $userA = staffIn($a, 'Admissions manager');

    Tenant::set($b);
    [$family, , $student] = familyIn($b);
    $appB = \App\Models\Application::create([
        'ref_no' => 'APP-B-1', 'student_id' => $student->id, 'family_id' => $family->id,
        'campus_id' => \App\Models\Campus::first()->id, 'grade_id' => \App\Models\Grade::first()->id,
        'academic_year' => 2027, 'stage' => 'Application Started',
    ]);
    Tenant::clear();

    $this->actingAs($userA)->withSession(['school_id' => $a->id])->get('/applications/'.$appB->id)->assertNotFound();
});

it('scopes lists to the current school only', function () {
    $a = makeSchool('alpha');
    $b = makeSchool('bravo');
    inquiryIn($a, ['parent_name' => 'Only in A']);
    inquiryIn($b, ['parent_name' => 'Only in B']);

    Tenant::set($a);
    expect(Inquiry::pluck('parent_name')->all())->toContain('Only in A')->not->toContain('Only in B');
    Tenant::set($b);
    expect(Inquiry::pluck('parent_name')->all())->toContain('Only in B')->not->toContain('Only in A');
});

it('uses the session school for staff and only allows schools the user belongs to', function () {
    $a = makeSchool('alpha');
    $b = makeSchool('bravo');
    $user = staffIn($a, 'Admissions manager');

    $this->actingAs($user)->withSession(['school_id' => $b->id])->get('/inquiries')->assertOk();
    // Switching to a school the user is not in is refused.
    $this->actingAs($user)->post('/switch-school/'.$b->id)->assertNotFound();
});
