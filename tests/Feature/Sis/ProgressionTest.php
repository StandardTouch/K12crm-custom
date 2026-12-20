<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Sis\Course;
use App\Models\Sis\CoursePrerequisite;
use App\Models\Sis\GraduationRequirement;
use App\Models\Sis\Intervention;
use App\Models\Sis\Subject;
use App\Models\Sis\SubjectChoice;
use App\Models\Sis\SubjectWindow;
use App\Models\Sis\SubjectWindowOption;
use App\Models\Sis\TermResult;
use App\Models\Sis\StudentTarget;
use App\Models\Guardian;
use App\Services\Sis\Progression;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

/** Adds an elective course with credits, a window open today for every audience, and an option with a capacity. */
function pgFixture(?int $capacity = null, string $audience = 'both'): array
{
    $f = gbReportFixture();
    return inSchool($f['school'], function () use ($f, $capacity, $audience) {
        $f['group']->course->forceFill(['credits' => 1.0])->save();
        $artSubject = Subject::create(['code' => 'ART', 'name_en' => 'Art', 'name_ar' => 'فن']);
        $art = Course::create(['subject_id' => $artSubject->id, 'grade_id' => $f['section']->grade_id, 'credits' => 0.5, 'is_elective' => true]);
        $window = SubjectWindow::create([
            'academic_year_id' => $f['year']->id, 'name' => 'Electives', 'audience' => $audience,
            'opens_on' => Carbon::today()->subDay()->toDateString(), 'closes_on' => Carbon::today()->addWeek()->toDateString(),
        ]);
        SubjectWindowOption::create(['window_id' => $window->id, 'course_id' => $art->id, 'capacity' => $capacity]);

        return $f + ['art' => $art, 'window' => $window, 'artSubject' => $artSubject];
    });
}

it('records a choice in an open window, and waitlists when the course is full', function () {
    $f = pgFixture(capacity: 1);
    [$amal, $bilal] = $f['students'];
    inSchool($f['school'], function () use ($f, $amal, $bilal) {
        $first = Progression::choose($f['window'], $amal, $f['art'], ['user' => $f['registrar']]);
        $second = Progression::choose($f['window'], $bilal, $f['art'], ['user' => $f['registrar']]);
        expect($first->status)->toBe('chosen')
            ->and($second->status)->toBe('waitlisted');
    });
});

it('refuses a choice outside the window, for a course not offered, and for a parent when the window is for students', function () {
    $f = pgFixture(audience: 'students');
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $amal) {
        $closed = SubjectWindow::create([
            'academic_year_id' => $f['year']->id, 'name' => 'Old', 'audience' => 'both',
            'opens_on' => '2020-01-01', 'closes_on' => '2020-02-01',
        ]);
        expect(fn () => Progression::choose($closed, $amal, $f['art'], ['user' => $f['registrar']]))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        $maths = $f['group']->course;
        expect(fn () => Progression::choose($f['window'], $amal, $maths, ['user' => $f['registrar']]))
            ->toThrow(\Illuminate\Validation\ValidationException::class);

        $guardian = Guardian::where('family_id', $amal->family_id)->firstOrFail();
        expect(fn () => Progression::choose($f['window'], $amal, $f['art'], ['guardian' => $guardian]))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
    });
});

it('checks prerequisites against the best mark, and lets the choice through once it is met', function () {
    $f = pgFixture();
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $amal) {
        // Art needs Maths at 70 first. Amal's Maths mark is 84 (a computed term mark).
        CoursePrerequisite::create(['school_id' => $f['school']->id, 'course_id' => $f['art']->id, 'requires_course_id' => $f['group']->course_id, 'min_percent' => 70]);
        expect(Progression::missingPrerequisites($f['art'], $amal))->toBe([]);

        CoursePrerequisite::query()->update(['min_percent' => 90]);
        expect(Progression::missingPrerequisites($f['art'], $amal))->toHaveCount(1);
        expect(fn () => Progression::choose($f['window'], $amal, $f['art'], ['user' => $f['registrar']]))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
    });
});

it('counts credits from passed courses against graduation requirements', function () {
    $f = pgFixture();
    [$amal, $bilal] = $f['students'];
    inSchool($f['school'], function () use ($f, $amal, $bilal) {
        GraduationRequirement::create(['school_id' => $f['school']->id, 'subject_id' => $f['group']->course->subject_id, 'area' => 'Maths', 'credits_required' => 1]);
        GraduationRequirement::create(['school_id' => $f['school']->id, 'area' => 'Any', 'credits_required' => 2]);

        $rows = collect(Progression::eligibility($amal))->keyBy('area');
        expect($rows['Maths'])->toMatchArray(['earned' => 1.0, 'met' => true])
            ->and($rows['Any'])->toMatchArray(['earned' => 1.0, 'met' => false]); // no subject: every passed course counts
        // Carla's mark in Maths is 0: a failed course earns nothing.
        expect(collect(Progression::eligibility($f['students'][2]))->firstWhere('area', 'Maths')['earned'])->toBe(0.0);
    });
});

it('builds the progress history per period with the target, and refuses a target out of range', function () {
    $f = pgFixture();
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $amal) {
        $second = \App\Models\Sis\GradingPeriod::create(['term_id' => $f['period']->term_id, 'name' => 'Period 2', 'starts_on' => '2026-12-16', 'ends_on' => '2027-03-01']);
        TermResult::create([
            'school_id' => $f['school']->id, 'student_id' => $amal->id, 'class_group_id' => $f['group']->id,
            'grading_period_id' => $second->id, 'percent' => 91, 'rule_version' => 'test', 'computed_at' => now(),
        ]);
        Progression::setTarget($amal, $f['group']->course->subject_id, 85, null, $f['head']);

        $history = Progression::history($amal);
        expect($history['periods'])->toHaveCount(2)
            ->and($history['subjects'][0]['points'][1]['percent'])->toBe(91.0)
            ->and($history['subjects'][0]['target'])->toBe(85.0);

        expect(fn () => Progression::setTarget($amal, $f['group']->course->subject_id, 120, null, $f['head']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
        expect(StudentTarget::count())->toBe(1);
    });
});

it('makes a support plan, needs an outcome before it is marked done, and then closes it', function () {
    $f = pgFixture();
    [$amal] = $f['students'];
    inSchool($f['school'], function () use ($f, $amal) {
        $plan = Progression::openIntervention($amal, ['title' => 'Reading group', 'starts_on' => '2026-12-21'], $f['head']);
        expect($plan->status)->toBe('planned');
        expect(fn () => Progression::updateIntervention($plan, ['status' => 'done'], $f['head']))
            ->toThrow(\Illuminate\Validation\ValidationException::class);
        $done = Progression::updateIntervention($plan, ['status' => 'done', 'outcome' => 'Reads at age level'], $f['head']);
        expect($done->status)->toBe('done')->and(Intervention::count())->toBe(1);
    });
});

it('lets a guardian record a choice for their child only through the parent route', function () {
    $f = pgFixture();
    [$amal, $bilal] = $f['students'];
    $guardian = inSchool($f['school'], fn () => Guardian::where('family_id', $amal->family_id)->firstOrFail());

    $this->actingAs($guardian, 'parent')->withSession(['school_id' => $f['school']->id])
        ->post('/parent/sis/progression/choices', ['student_id' => $amal->id, 'window_id' => $f['window']->id, 'course_id' => $f['art']->id])
        ->assertRedirect();
    expect(inSchool($f['school'], fn () => SubjectChoice::where('student_id', $amal->id)->count()))->toBe(1);

    $this->actingAs($guardian, 'parent')->withSession(['school_id' => $f['school']->id])
        ->post('/parent/sis/progression/choices', ['student_id' => $bilal->id, 'window_id' => $f['window']->id, 'course_id' => $f['art']->id])
        ->assertNotFound();
});

it('shows the progression page to the head with a student selected', function () {
    $f = pgFixture();
    [$amal] = $f['students'];
    $this->actingAs($f['head'])->withSession(['school_id' => $f['school']->id])
        ->get('/sis/progression?student='.$amal->id)
        ->assertInertia(fn (AssertableInertia $page) => $page->component('Sis/Progression/Index', false)->has('windows', 1));
});
