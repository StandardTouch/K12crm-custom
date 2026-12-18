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
