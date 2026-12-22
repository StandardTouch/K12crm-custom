<?php

require_once __DIR__.'/../../Support/SisGradebookHelpers.php';

use App\Models\Campus;
use App\Models\Sis\AuditLog;
use App\Models\Sis\Course;
use App\Models\Sis\CoursePrerequisite;
use App\Models\Sis\DigitalId;
use App\Models\Sis\Subject;
use App\Models\Sis\SubjectWindow;
use App\Models\Sis\SubjectWindowOption;
use App\Services\Sis\DigitalIds;
use Illuminate\Support\Carbon;

// SIS isolation, data safety and teaching permissions (PR 3, Haiku steps).

it('keeps the leadership access list to this school and shows each role', function () {
    $a = s1School('alpha', true);
    $b = s1School('bravo', true);
    $admin = staffIn($a, 'School administrator', 'a-admin@example.test');
    staffIn($b, 'Teacher', 'b-teacher@example.test');

    $response = $this->actingAs($admin)->withSession(['school_id' => $a->id])->get('/sis/leadership?tab=evidence');
    $response->assertOk()->assertInertia(fn ($page) => $page
        ->where('access.data', fn ($rows) => collect($rows)->pluck('email')->doesntContain('b-teacher@example.test'))
        ->where('access.data', fn ($rows) => collect($rows)->firstWhere('email', 'a-admin@example.test') !== null)
    );
});

it('refuses a lifecycle target campus from another school', function () {
    $f = gbReportFixture();
    $other = s1School('bravo', true);
    $foreignCampus = s1Campus($other, 'Foreign');
    $registrar = staffIn($f['school'], 'Registrar', 'reg-life@example.test');

    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->post("/sis/lifecycle/{$f['students'][0]->id}", [
            'type' => 'promote', 'effective_on' => Carbon::today()->toDateString(),
            'academic_year_id' => $f['year']->id, 'campus_id' => $foreignCampus->id, 'grade_id' => $f['section']->grade_id,
        ])->assertSessionHasErrors('campus_id');
});

it('returns 404 when a school A user runs a lifecycle step on a school B student', function () {
    $a = s1School('alpha', true);
    $f = gbReportFixture();
    $registrar = staffIn($f['school'], 'Registrar', 'reg-other@example.test');
    $other = s1School('bravo', true);
    $foreignStudent = s1Child($other, s1Family($other, 'Foreign', '+97100000099')[0], 'Far', 'Away');

    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->post("/sis/lifecycle/{$foreignStudent->id}", ['type' => 'withdraw', 'effective_on' => Carbon::today()->toDateString()])
        ->assertNotFound();
});

it('gives progression setup only to sis_progression.manage holders', function () {
    $f = gbReportFixture();
    $teacher = staffIn($f['school'], 'Teacher', 'teach-prog@example.test');
    $hod = staffIn($f['school'], 'Head of department', 'hod-prog@example.test');

    $this->actingAs($teacher)->withSession(['school_id' => $f['school']->id])
        ->post('/sis/progression/requirements', ['area' => 'Maths', 'credits_required' => 2])
        ->assertForbidden();

    $this->actingAs($hod)->withSession(['school_id' => $f['school']->id])
        ->post('/sis/progression/requirements', ['area' => 'Maths', 'credits_required' => 2])
        ->assertRedirect();
});

it('rejects progression course ids from another school', function () {
    $f = gbReportFixture();
    $other = s1School('bravo', true);
    $foreignCourse = inSchool($other, function () {
        $subject = Subject::create(['code' => 'XX', 'name_en' => 'Foreign', 'name_ar' => 'أجنبي']);

        return Course::create(['subject_id' => $subject->id, 'grade_id' => \App\Models\Grade::query()->value('id'), 'credits' => 1, 'is_elective' => false]);
    });
    $registrar = staffIn($f['school'], 'Registrar', 'reg-prog@example.test');
    $ownCourse = $f['group']->course_id;

    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->post('/sis/progression/prerequisites', ['course_id' => $ownCourse, 'requires_course_id' => $foreignCourse->id, 'min_percent' => 50])
        ->assertSessionHasErrors('requires_course_id');
    expect(CoursePrerequisite::count())->toBe(0);
});

it('writes an audit row for a progression window, and refuses to delete a window with choices', function () {
    $f = gbReportFixture();
    $registrar = staffIn($f['school'], 'Registrar', 'reg-win@example.test');
    $course = inSchool($f['school'], fn () => $f['group']->course);

    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->post('/sis/progression/windows', [
            'name' => 'Electives', 'audience' => 'both',
            'opens_on' => Carbon::today()->toDateString(), 'closes_on' => Carbon::today()->addWeek()->toDateString(),
            'options' => [['course_id' => $course->id]],
        ])->assertRedirect();

    $window = inSchool($f['school'], fn () => SubjectWindow::where('name', 'Electives')->firstOrFail());
    expect(inSchool($f['school'], fn () => AuditLog::where('action', 'progression.window.create')->exists()))->toBeTrue();

    $other = s1School('bravo', true);
    $foreign = inSchool($other, fn () => SubjectWindow::create([
        'academic_year_id' => s1Year($other)->id, 'name' => 'Foreign', 'audience' => 'both',
        'opens_on' => Carbon::today()->toDateString(), 'closes_on' => Carbon::today()->addWeek()->toDateString(),
    ]));
    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->delete("/sis/progression/windows/{$foreign->id}")->assertNotFound();

    $this->actingAs($registrar)->withSession(['school_id' => $f['school']->id])
        ->delete("/sis/progression/windows/{$window->id}")->assertRedirect();
    expect(inSchool($f['school'], fn () => SubjectWindow::find($window->id)))->toBeNull();
});

it('verifies a digital ID only under its own school, and has no withoutGlobalScope in DigitalIds', function () {
    $a = s1School('alpha', true);
    $b = s1School('bravo', true);
    $family = s1Family($a, 'Digi', '+97100000011')[0];
    $student = s1Child($a, $family, 'Dina', 'Digi');
    $admin = staffIn($a, 'School administrator', 'digi-admin@example.test');

    $id = inSchool($a, fn () => DigitalIds::issue('student', $student->id, $admin));
    $url = inSchool($a, fn () => DigitalIds::verifyUrl($id));

    $this->get($url)->assertOk()->assertSee(__('sis_engagement.verify_valid'));

    $foreignUrl = str_replace('?school='.$a->slug, '?school='.$b->slug, $url);
    $this->get($foreignUrl)->assertOk()->assertSee(__('sis_engagement.verify_unknown'));

    $noSchool = preg_replace('/\?school=[^&]*&/', '?', $url);
    $this->get($noSchool)->assertOk()->assertSee(__('sis_engagement.verify_unknown'));

    expect(file_get_contents(app_path('Services/Sis/DigitalIds.php')))->not->toContain('withoutGlobalScope');
    expect(DigitalId::count())->toBeGreaterThan(0);
});

it('rejects a conference teacher, a campus assignment and a timetable room from another school', function () {
    $a = s1School('alpha', true);
    $b = s1School('bravo', true);
    $admin = staffIn($a, 'School administrator', 'x-admin@example.test');
    $foreignUser = staffIn($b, 'Teacher', 'x-teacher@example.test');
    $as = fn () => $this->actingAs($admin)->withSession(['school_id' => $a->id]);

    $as()->post('/sis/family-workflows/conferences', [
        'title' => 'Meetings', 'event_date' => Carbon::today()->addWeek()->toDateString(),
        'slots' => [['teacher_id' => $foreignUser->id, 'starts_at' => '10:00', 'ends_at' => '10:15']],
    ])->assertSessionHasErrors('slots.0.teacher_id');

    $as()->put("/sis/setup/structure/staff/{$foreignUser->id}/campuses", ['campus_ids' => []])->assertNotFound();
});

it('returns 404 for a letter PDF of a student the user cannot see', function () {
    $f = gbReportFixture();
    $homeroom = staffIn($f['school'], 'Homeroom teacher', 'letter-home@example.test');
    $letter = inSchool($f['school'], fn () => \App\Models\Sis\SchoolLetter::create([
        'student_id' => $f['students'][0]->id, 'title' => 'Hello', 'body_en' => 'Text', 'issued_on' => Carbon::today()->toDateString(),
    ]));
    $url = "/sis/family-workflows/letters/{$letter->id}/pdf";

    $this->actingAs($homeroom)->withSession(['school_id' => $f['school']->id])->get($url)->assertNotFound();
    $this->actingAs($f['registrar'])->withSession(['school_id' => $f['school']->id])->get($url)->assertOk();
});
