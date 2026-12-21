<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Inquiry;
use App\Models\Student;
use App\Support\Tenant;

beforeEach(function () {
    $this->school = makeSchool('pipeline-inq');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->session = ['school_id' => $this->school->id];
});

it('shows a new inquiry in the New Inquiry column, and hides it once it has an application', function () {
    $inquiry = inSchool($this->school, function () {
        $campus = Campus::create(['name' => 'Main', 'address' => 'Dubai', 'is_demo' => false]);
        $grade = Grade::create(['name' => 'KG1', 'sort_order' => 1, 'min_age' => 4, 'max_age' => 5]);

        return Inquiry::create([
            'ref_no' => 'INQ-TEST-1', 'family_id' => null, 'campus_id' => $campus->id, 'grade_id' => $grade->id,
            'parent_name' => 'Parent Test', 'child_name' => 'Child Test', 'phone' => '0500000001',
            'language' => 'en', 'source' => 'web', 'status' => 'New', 'score' => 0,
        ]);
    });

    $this->actingAs($this->admin)->withSession($this->session)->get('/pipeline')->assertInertia(fn ($page) => $page
        ->component('Admissions/Pipeline', false)
        ->where('columns', fn ($columns) => collect(collect($columns)->firstWhere('stage', 'New Inquiry')['cards'])
            ->contains(fn ($c) => ($c['kind'] ?? null) === 'inquiry' && $c['id'] === $inquiry->id)));

    inSchool($this->school, function () use ($inquiry) {
        $family = Family::create(['name' => 'Parent Test', 'primary_phone' => '0500000001', 'primary_email' => 'pt@example.test']);
        $student = Student::create(['school_id' => $this->school->id, 'family_id' => $family->id, 'first_name' => 'Child', 'last_name' => 'Test', 'date_of_birth' => '2020-01-01']);
        Application::create([
            'ref_no' => 'APP-TEST-1', 'inquiry_id' => $inquiry->id, 'stage' => 'Application Started', 'academic_year' => '2027',
            'student_id' => $student->id, 'family_id' => $family->id, 'campus_id' => $inquiry->campus_id, 'grade_id' => $inquiry->grade_id,
        ]);
    });

    $this->actingAs($this->admin)->withSession($this->session)->get('/pipeline')->assertInertia(fn ($page) => $page
        ->where('columns', fn ($columns) => ! collect(collect($columns)->firstWhere('stage', 'New Inquiry')['cards'])
            ->contains(fn ($c) => ($c['kind'] ?? null) === 'inquiry' && $c['id'] === $inquiry->id)));
});
