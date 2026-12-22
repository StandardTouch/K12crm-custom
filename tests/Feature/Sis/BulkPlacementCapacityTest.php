<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Grade;
use App\Models\Section;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\AuditLog;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\Students;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

afterEach(fn () => Carbon::setTestNow());

function bpFixture(string $slug, int $children = 2, int $maxSeats = 24, int $sold = 0): array
{
    Carbon::setTestNow('2026-10-01');
    $school = s1School($slug, true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $grade = inSchool($school, fn () => Grade::first()->id);
    $section = s1Section($school, $year, 'A', $campus, $grade);
    inSchool($school, fn () => $section->update(['max_seats' => $maxSeats, 'enrolled' => $sold]));
    $students = [];
    for ($i = 0; $i < $children; $i++) {
        [$family] = s1Family($school, "Bp{$i}", '05'.random_int(10000000, 99999999));
        $student = s1Child($school, $family, "Kid{$i}", 'Bp');
        inSchool($school, fn () => Enrollment::create([
            'student_id' => $student->id, 'academic_year_id' => $year->id, 'campus_id' => $campus,
            'grade_id' => $grade, 'status' => 'active', 'starts_on' => '2026-09-01', 'source' => 'direct',
        ]));
        $students[] = $student;
    }
    $registrar = staffIn($school, 'Registrar');

    return compact('school', 'year', 'campus', 'grade', 'section', 'students', 'registrar');
}

function bpUrl(array $f): string
{
    return "/sis/placement?year_id={$f['year']->id}&campus_id={$f['campus']}&grade_id={$f['grade']}";
}

function bpPost(array $f, array $extra = []): array
{
    return $extra + [
        'section_id' => $f['section']->id, 'student_ids' => array_map(fn ($s) => $s->id, $f['students']), 'starts_on' => '2026-10-01',
    ];
}

it('lists unplaced students and includes admissions sections of the same start year', function () {
    $f = bpFixture('bp-list', 1, 24, 3);
    inSchool($f['school'], fn () => Section::create([
        'campus_id' => $f['campus'], 'grade_id' => $f['grade'], 'academic_year' => 2026, 'name' => 'B', 'max_seats' => 2, 'enrolled' => 2,
    ]));

    $this->actingAs($f['registrar'])->withSession(['school_id' => $f['school']->id])->get(bpUrl($f))->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component('Sis/Students/Placement', false)
            ->where('unplaced.0.studentId', $f['students'][0]->id)
            ->where('sections.0.used', 3)
            ->where('sections.1.name', 'B')
            ->where('sections.1.free', 0));
});

it('places selected students and refuses over capacity without a reason', function () {
    $f = bpFixture('bp-full', 2, 1);

    $as = fn () => $this->actingAs($f['registrar'])->withSession(['school_id' => $f['school']->id]);
    $as()->post('/sis/placement', bpPost($f, ['student_ids' => [$f['students'][0]->id]]))->assertSessionHasNoErrors();
    $as()->post('/sis/placement', bpPost($f, ['student_ids' => [$f['students'][1]->id], 'starts_on' => '2026-10-02']))
        ->assertSessionHasErrors('placement');

    inSchool($f['school'], fn () => expect(SectionPlacement::count())->toBe(1));
});

it('places over capacity with a reason and audits it', function () {
    $f = bpFixture('bp-over', 2, 1);

    $as = fn () => $this->actingAs($f['registrar'])->withSession(['school_id' => $f['school']->id]);
    $as()->post('/sis/placement', bpPost($f, ['student_ids' => [$f['students'][0]->id]]))->assertSessionHasNoErrors();
    $as()->post('/sis/placement', bpPost($f, ['student_ids' => [$f['students'][1]->id], 'starts_on' => '2026-10-02', 'reason' => 'Twins']))
        ->assertSessionHasNoErrors();

    inSchool($f['school'], function () {
        $log = AuditLog::where('action', 'student.place')->orderByDesc('id')->first();
        expect(SectionPlacement::count())->toBe(2)->and($log->after['over_capacity'])->toBeTrue()->and($log->after['reason'])->toBe('Twins');
    });
});

it('refuses a section of another grade, campus or year', function () {
    $f = bpFixture('bp-mismatch', 1);
    $otherGrade = inSchool($f['school'], fn () => Grade::create(['name' => 'Grade 4', 'sort_order' => 4, 'min_age' => 9, 'max_age' => 10])->id);
    $otherCampus = s1Campus($f['school'], 'North')->id;
    $otherYear = inSchool($f['school'], fn () => AcademicYear::create(['name' => '2027-2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-06-30', 'status' => 'draft']));

    $cases = [
        'sis_students.error_section_grade' => s1Section($f['school'], $f['year'], 'G', $f['campus'], $otherGrade),
        'sis_students.error_section_campus' => s1Section($f['school'], $f['year'], 'C', $otherCampus, $f['grade']),
        'sis_students.error_section_year' => s1Section($f['school'], $otherYear, 'Y', $f['campus'], $f['grade']),
    ];
    inSchool($f['school'], function () use ($f, $cases) {
        foreach ($cases as $key => $section) {
            expect(fn () => Students::place($f['students'][0], $section, Carbon::parse('2026-10-01'), $f['registrar']))
                ->toThrow(SisRuleException::class, __($key, ['section' => $section->name]));
        }
        expect(SectionPlacement::count())->toBe(0);
    });
});

it('defaults the student page placement date to the enrolment start for a draft-year student', function () {
    $f = bpFixture('bp-draft', 1);
    inSchool($f['school'], fn () => Enrollment::query()->update(['starts_on' => '2027-09-01']));

    $this->actingAs($f['registrar'])->withSession(['school_id' => $f['school']->id])
        ->get('/sis/students/'.$f['students'][0]->id)
        ->assertInertia(fn (AssertableInertia $p) => $p->where('placeFrom', '2027-09-01'));
});

it('isolates schools and refuses teachers', function () {
    $f = bpFixture('bp-a', 1);
    $b = bpFixture('bp-b', 1);
    $as = fn () => $this->actingAs($f['registrar'])->withSession(['school_id' => $f['school']->id]);

    $as()->get("/sis/placement?year_id={$b['year']->id}")->assertNotFound();
    $as()->get("/sis/placement?grade_id={$b['grade']}")->assertNotFound();
    $as()->get("/sis/placement?campus_id={$b['campus']}")->assertNotFound();
    $as()->post('/sis/placement', bpPost($f, ['student_ids' => [$b['students'][0]->id]]))->assertNotFound();
    $as()->postJson('/sis/placement', bpPost($f, ['section_id' => $b['section']->id]))->assertStatus(422);

    $teacher = staffIn($f['school'], 'Teacher');
    $this->actingAs($teacher)->withSession(['school_id' => $f['school']->id])->get('/sis/placement')->assertForbidden();
    $this->actingAs($teacher)->withSession(['school_id' => $f['school']->id])->post('/sis/placement', bpPost($f))->assertForbidden();
});
