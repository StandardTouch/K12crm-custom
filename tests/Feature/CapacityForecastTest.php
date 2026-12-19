<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\SeatCapacity;
use App\Models\Student;
use App\Services\CapacityForecast;
use App\Support\Tenant;

it('forecasts next year from retention and weighted pipeline, and flags over-capacity grades', function () {
    $school = makeSchool('forecast');
    [$family] = familyIn($school, 'Alpha');
    Tenant::set($school);
    $campus = Campus::first();
    $prev = Grade::firstOrCreate(['school_id' => $school->id, 'name' => 'KG2'], ['sort_order' => 1]);
    $next = Grade::firstOrCreate(['school_id' => $school->id, 'name' => 'Grade 1'], ['sort_order' => 2]);
    // Ten children enrolled in KG2 this year (one application per child per year).
    for ($i = 0; $i < 10; $i++) {
        $student = Student::create(['school_id' => $school->id, 'family_id' => $family->id, 'first_name' => 'K'.$i, 'last_name' => 'Child']);
        Application::create(['ref_no' => 'K'.$i, 'student_id' => $student->id, 'family_id' => $family->id, 'campus_id' => $campus->id,
            'grade_id' => $prev->id, 'academic_year' => 2026, 'stage' => 'Enrolled']);
    }
    // Four applications for Grade 1 next year at Offer Accepted (0.9 each).
    for ($i = 0; $i < 4; $i++) {
        $student = Student::create(['school_id' => $school->id, 'family_id' => $family->id, 'first_name' => 'G'.$i, 'last_name' => 'Child']);
        Application::create(['ref_no' => 'G'.$i, 'student_id' => $student->id, 'family_id' => $family->id, 'campus_id' => $campus->id,
            'grade_id' => $next->id, 'academic_year' => 2027, 'stage' => 'Offer Accepted']);
    }
    SeatCapacity::create(['school_id' => $school->id, 'campus_id' => $campus->id, 'grade_id' => $next->id, 'academic_year' => 2027, 'max_seats' => 10]);

    $row = collect(CapacityForecast::forYear(2027))->firstWhere('grade', 'Grade 1');

    // retained = round(10 * 0.9) = 9; pipeline = 4 * 0.9 = 3.6; forecast = round(9 + 3.6) = 13 > 10
    expect($row['retained'])->toBe(9)
        ->and($row['pipeline_weighted'])->toBe(3.6)
        ->and($row['forecast'])->toBe(13)
        ->and($row['status'])->toBe('Over');
});
