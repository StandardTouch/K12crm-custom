<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Sis\MedicalAlert;
use App\Models\Sis\PickupPerson;
use App\Models\Sis\StudentGuardian;
use App\Services\Sis\Safety;
use Inertia\Testing\AssertableInertia;

it('shows a parent one child page with siblings, contacts, pickup people and medical alerts, and refuses a restricted sibling', function () {
    $school = s1School('pchild', true);
    s1Year($school);
    [$family, $guardian] = s1Family($school, 'Ahmadi', '0590000001');
    $omar = s1Child($school, $family, 'Omar', 'Ahmadi');
    $nour = s1Child($school, $family, 'Nour', 'Ahmadi');
    $nurse = staffIn($school, 'Nurse', 'nurse-pchild@pchild.test');
    inSchool($school, function () use ($guardian, $omar, $nour, $nurse) {
        StudentGuardian::create(['school_id' => $guardian->school_id, 'student_id' => $omar->id, 'guardian_id' => $guardian->id, 'can_view' => true]);
        StudentGuardian::create(['school_id' => $guardian->school_id, 'student_id' => $nour->id, 'guardian_id' => $guardian->id, 'can_view' => true, 'restricted' => true, 'restricted_reason' => 'Court order']);
        Safety::addAlert($omar, ['severity' => 'high', 'condition' => 'Nut allergy', 'instructions_en' => 'Epipen in the nurse office', 'visible_to' => 'all_staff'], $nurse);
        PickupPerson::create(['school_id' => $guardian->school_id, 'student_id' => $omar->id, 'name' => 'Grandpa Ali', 'relation' => 'Grandfather',
            'id_number' => '784111122223333', 'active' => true]);
    });

    $this->actingAs($guardian, 'parent')->get('/parent/sis/children/'.$omar->id)
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.name', 'Omar Ahmadi')
            ->where('siblings', fn ($s) => count($s) === 0)
            ->where('sections', function ($all) {
                // Other areas add their own sections too; check the profile one.
                $sec = array_values(array_filter(collect($all)->toArray(), fn ($s) => $s['key'] === 'profile'));

                return count($sec) === 1
                    && $sec[0]['data']['alerts'][0]['condition'] === 'Nut allergy'
                    && $sec[0]['data']['pickup'][0]['name'] === 'Grandpa Ali'
                    && ! array_key_exists('idMasked', $sec[0]['data']['pickup'][0])
                    && ! str_contains(json_encode(collect($all)->toArray()), '784111122223333');
            }));

    inSchool($school, fn () => $omar->forceFill(['student_no' => 'PC-0001'])->save());

    // Nour is restricted for this guardian: not on the child page, not on the dashboard.
    $this->actingAs($guardian, 'parent')->get('/parent/sis/children/'.$nour->id)->assertNotFound();
    $this->actingAs($guardian, 'parent')->get('/parent')
        ->assertInertia(fn (AssertableInertia $page) => $page->has('children', 1)->where('children.0.sisUrl', '/parent/sis/children/'.$omar->id));
});

it('shows siblings the guardian can see on the switcher', function () {
    $school = s1School('pchild2', true);
    s1Year($school);
    [$family, $guardian] = s1Family($school, 'Saleh', '0590000002');
    $one = s1Child($school, $family, 'Layla', 'Saleh');
    $two = s1Child($school, $family, 'Zain', 'Saleh');
    $this->actingAs($guardian, 'parent')->get('/parent/sis/children/'.$one->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('siblings', fn ($s) => count($s) === 1 && $s[0]['id'] === $two->id));
});
