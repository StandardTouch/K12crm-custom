<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Models\School;
use App\Models\User;
use App\Services\DemoData;
use App\Support\Tenant;

it('removes demo records, keeps the school setup and the real staff', function () {
    $school = makeSchool('alpha');
    $real = staffIn($school, 'Admissions manager', 'real@alpha.test');
    $demo = staffIn($school, 'Admissions officer', 'demo@alpha.test');
    $demo->forceFill(['is_demo' => true])->save();
    $inquiry = inquiryIn($school);
    $inquiry->forceFill(['is_demo' => true])->save();
    $real->forceFill(['is_demo' => false])->save();

    DemoData::remove($school->id);

    expect(Inquiry::withoutGlobalScopes()->find($inquiry->id))->toBeNull();
    expect(User::find($demo->id))->toBeNull();
    expect(User::find($real->id))->not->toBeNull();
    expect(School::find($school->id))->not->toBeNull();
    expect(Campus::withoutGlobalScopes()->where('school_id', $school->id)->count())->toBe(1);
    expect(Grade::withoutGlobalScopes()->where('school_id', $school->id)->count())->toBe(1);
});

it('never removes records of another school when limited to one school', function () {
    $a = makeSchool('alpha');
    $b = makeSchool('bravo');
    $inqA = inquiryIn($a);
    $inqB = inquiryIn($b);
    $inqA->forceFill(['is_demo' => true])->save();
    $inqB->forceFill(['is_demo' => true])->save();

    DemoData::remove($a->id);

    expect(Inquiry::withoutGlobalScopes()->find($inqA->id))->toBeNull();
    expect(Inquiry::withoutGlobalScopes()->find($inqB->id))->not->toBeNull();
});

it('leaves real records alone even when the school is a demo school', function () {
    $school = makeSchool('alpha');
    $real = inquiryIn($school);

    DemoData::remove();

    expect(Inquiry::withoutGlobalScopes()->find($real->id))->not->toBeNull();
});

it('lets an administrator remove demo data from settings, and not other roles', function () {
    $school = makeSchool('alpha');
    $admin = staffIn($school, 'School administrator');
    $officer = staffIn($school, 'Admissions officer');
    $inquiry = inquiryIn($school);
    $inquiry->forceFill(['is_demo' => true])->save();

    $this->actingAs($officer)->withSession(['school_id' => $school->id])->post('/settings/demo/remove')->assertForbidden();
    expect(Inquiry::withoutGlobalScopes()->find($inquiry->id))->not->toBeNull();

    $this->actingAs($admin)->withSession(['school_id' => $school->id])->post('/settings/demo/remove')->assertRedirect();
    expect(Inquiry::withoutGlobalScopes()->find($inquiry->id))->toBeNull();
});
