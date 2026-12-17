<?php

it('keeps the school object on the dashboard so the logo and theme still load', function () {
    $school = makeSchool('shared-prop');
    $school->update(['logo_path' => '/brand/shared-prop.png']);
    $admin = staffIn($school, 'School administrator');

    $this->actingAs($admin)->withSession(['school_id' => $school->id])
        ->get('/')
        ->assertInertia(fn ($page) => $page
            ->where('school.logo', '/brand/shared-prop.png')
            ->where('schoolName', $school->name));
});
