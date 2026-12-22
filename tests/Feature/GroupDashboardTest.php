<?php

use App\Models\EducationGroup;
use App\Models\Inquiry;
use App\Models\School;
use App\Services\GroupDashboard;
use App\Support\Tenant;

it('counts each school in the group on its own, and leaves other groups out', function () {
    $a = makeSchool('grp-a');
    $b = makeSchool('grp-b');
    $other = makeSchool('grp-other');
    $other->update(['education_group_id' => EducationGroup::create(['name' => 'Other group', 'is_demo' => false])->id]);

    inSchool($a, fn () => inquiryIn($a));
    inSchool($a, fn () => inquiryIn($a, ['phone' => '+97150000009']));
    inSchool($b, fn () => inquiryIn($b));

    $rows = GroupDashboard::forGroup($a->education_group_id, 2027)->keyBy('school');

    expect($rows->keys()->all())->toContain('Grp-a School', 'Grp-b School')->not->toContain('Grp-other School')
        ->and($rows['Grp-a School']['inquiries'])->toBe(2)
        ->and($rows['Grp-b School']['inquiries'])->toBe(1);
});

it('refuses the group dashboard to a school administrator who is not a group administrator', function () {
    $school = makeSchool('grp-perm');
    $staff = staffIn($school, 'Finance officer');
    Tenant::set($school);
    Tenant::clear();

    $this->actingAs($staff)->get('/s/grp-perm/group')->assertForbidden();
});

it('clamps the year, marks member schools and keeps currencies apart', function () {
    $a = makeSchool('gd-a');
    $b = makeSchool('gd-b');
    $b->update(['currency' => 'OMR']);
    foreach ([$a, $b] as $school) {
        [, , $student] = familyIn($school);
        inSchool($school, function () use ($student) {
            $app = App\Models\Application::create(['family_id' => $student->family_id, 'student_id' => $student->id, 'campus_id' => App\Models\Campus::first()->id, 'grade_id' => App\Models\Grade::first()->id, 'academic_year' => 2027, 'stage' => 'Draft', 'ref_no' => 'APP-'.$student->id]);
            App\Models\Invoice::create(['application_id' => $app->id, 'number' => 'INV-'.$student->id, 'currency' => 'AED', 'status' => 'Unpaid', 'subtotal_minor' => 1500, 'vat_minor' => 0, 'total_minor' => 1500, 'issued_at' => now()]);
        });
    }
    $admin = staffIn($a, 'Group administrator');

    $this->actingAs($admin)->get('/s/gd-a/group?year=2090')->assertInertia(fn ($p) => $p
        ->where('year', now()->addYear()->year)
        ->where('rows.0.school_id', $a->id)->where('rows.0.slug', 'gd-a')->where('rows.0.member', true)->where('rows.1.member', false)
        ->where('totals.outstanding', fn ($o) => collect($o)->pluck('display')->sort()->values()->all() === ['AED 15.00', 'OMR 1.500']));
    $next = now()->year + 1;
    $this->get("/s/gd-a/group?year=$next")->assertInertia(fn ($p) => $p->where('year', $next));
});
