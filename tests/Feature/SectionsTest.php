<?php

use App\Models\Application;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Section;
use App\Models\SeatCapacity;
use App\Services\Pipeline;
use App\Services\Sections;
use App\Support\Tenant;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->school = makeSchool('sections');
    $this->other = makeSchool('sections-other');
    $this->admin = staffIn($this->school, 'School administrator');
    $this->officer = staffIn($this->school, 'Admissions officer');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($this->school->id);
    $this->campus = Campus::first();
    $this->grade = Grade::first();
    $this->capacity = SeatCapacity::create(['campus_id' => $this->campus->id, 'grade_id' => $this->grade->id, 'academic_year' => 2027, 'max_seats' => 99]);
    Section::create(['campus_id' => $this->campus->id, 'grade_id' => $this->grade->id, 'academic_year' => 2027, 'name' => 'A', 'max_seats' => 2]);
    Section::create(['campus_id' => $this->campus->id, 'grade_id' => $this->grade->id, 'academic_year' => 2027, 'name' => 'B', 'max_seats' => 1]);
    $this->apps = [];
    for ($i = 1; $i <= 4; $i++) {
        [$family, , $student] = familyIn($this->school, 'Sec'.$i);
        $this->apps[] = Application::create([
            'ref_no' => 'APP-SEC-'.$i, 'student_id' => $student->id, 'family_id' => $family->id,
            'campus_id' => $this->campus->id, 'grade_id' => $this->grade->id, 'academic_year' => '2027', 'stage' => 'Registration Pending',
        ]);
    }
    Tenant::clear();
    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId(null);
});

it('places each enrolment in the section with the most free seats, then blocks when all are full', function () {
    inSchool($this->school, function () {
        foreach (array_slice($this->apps, 0, 3) as $app) {
            Pipeline::move(Application::find($app->id), 'Enrolled', null, null, true);
        }
    });

    $names = inSchool($this->school, fn () => Section::orderBy('name')->get()->mapWithKeys(fn ($s) => [$s->name => $s->enrolled]))->all();
    expect($names)->toEqual(['A' => 2, 'B' => 1]);

    expect(fn () => inSchool($this->school, fn () => Pipeline::move(Application::find($this->apps[3]->id), 'Enrolled', null, null, true)))
        ->toThrow(ValidationException::class, 'Every section');
});

it('uses the sections as the grade\'s seats when they exist', function () {
    $free = inSchool($this->school, fn () => SeatCapacity::find($this->capacity->id)->availableSeats());
    expect($free)->toBe(3);
    expect(inSchool($this->school, fn () => Sections::totals($this->campus->id, $this->grade->id, 2027)))->toEqual(['max' => 3, 'enrolled' => 0]);
});

it('keeps enrolment unchanged for a grade with no sections', function () {
    inSchool($this->school, fn () => Section::query()->delete());
    inSchool($this->school, function () {
        Pipeline::move(Application::find($this->apps[0]->id), 'Enrolled', null, null, true);
    });
    expect(inSchool($this->school, fn () => Application::find($this->apps[0]->id)->section_id))->toBeNull();
});

it('will not cut a section below the students placed in it', function () {
    $a = inSchool($this->school, fn () => Section::where('name', 'A')->first());
    inSchool($this->school, fn () => Pipeline::move(Application::find($this->apps[0]->id), 'Enrolled', null, null, true));
    inSchool($this->school, fn () => Pipeline::move(Application::find($this->apps[1]->id), 'Enrolled', null, null, true));

    $this->actingAs($this->admin)->withSession($this->session)->patch('/seats/sections/'.$a->id, ['max_seats' => 1])->assertSessionHasErrors('max_seats');
});

it('lets only seat editors manage sections', function () {
    $this->actingAs($this->officer)->withSession($this->session)->post('/seats/sections', [
        'campus_id' => $this->campus->id, 'grade_id' => $this->grade->id, 'academic_year' => 2027, 'name' => 'C', 'max_seats' => 10,
    ])->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)->get('/seats/sections?year=2027')->assertOk();
});

it('keeps sections inside their own school', function () {
    expect(inSchool($this->other, fn () => Section::count()))->toBe(0);
});
