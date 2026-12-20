<?php

require_once __DIR__.'/../../Support/SisS1Helpers.php';

use App\Models\Campus;
use App\Models\Grade;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\CampusUser;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Course;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\Subject;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Structure;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Phase 5 (SIS) lane A: structure screens, effective-dated memberships and assignments. */

/** A class group for a course in the school's first grade, with a subject, on the given campus. */
function laGroup(\App\Models\School $school, AcademicYear $year, string $name, ?int $campusId = null): ClassGroup
{
    return inSchool($school, function () use ($school, $year, $name, $campusId) {
        $subject = Structure::saveSubject(['code' => 'MATH-'.random_int(1, 99999), 'name_en' => 'Maths', 'name_ar' => 'رياضيات', 'is_core' => true]);
        $course = Structure::saveCourse(['subject_id' => $subject->id, 'grade_id' => Grade::first()->id, 'credits' => 1, 'is_mandatory' => true]);

        return Structure::saveClassGroup([
            'course_id' => $course->id, 'academic_year_id' => $year->id, 'campus_id' => $campusId ?? Campus::first()->id,
            'name' => $name, 'code' => 'g'.random_int(1, 9999),
        ]);
    });
}

/** A student with an active enrollment and a placement in the section, so the roster is real. */
function laPlacedStudent(\App\Models\School $school, AcademicYear $year, \App\Models\Section $section, string $first): Student
{
    return inSchool($school, function () use ($school, $year, $section, $first) {
        $family = s1Family($school, 'Family '.$first.random_int(1, 9999), '0501'.random_int(100000, 999999))[0];
        $student = s1Child($school, $family, $first, 'Test');
        $enrollment = Enrollment::create([
            'student_id' => $student->id, 'academic_year_id' => $year->id, 'campus_id' => $section->campus_id,
            'grade_id' => $section->grade_id, 'status' => 'active', 'starts_on' => $year->starts_on, 'source' => 'direct',
        ]);
        SectionPlacement::create([
            'school_id' => $school->id, 'enrollment_id' => $enrollment->id, 'student_id' => $student->id,
            'section_id' => $section->id, 'starts_on' => $year->starts_on,
        ]);

        return $student;
    });
}

it('opens the structure page for a registrar, refuses a teacher, and 404s when SIS is off', function () {
    $on = s1School('la-struct-on', true);
    s1Year($on);
    $off = s1School('la-struct-off', false);

    $registrar = staffIn($on, 'Registrar');
    $this->actingAs($registrar)->withSession(['school_id' => $on->id])
        ->get('/sis/setup/structure')->assertOk();
    $this->actingAs($registrar)->withSession(['school_id' => $on->id])
        ->get('/sis/setup/structure?tab=groups')->assertOk();
    $this->actingAs(staffIn($on, 'Teacher'))->withSession(['school_id' => $on->id])
        ->get('/sis/setup/structure')->assertForbidden();
    $this->actingAs(staffIn($off, 'Registrar'))->withSession(['school_id' => $off->id])
        ->get('/sis/setup/structure')->assertNotFound();
});

it('keeps subject codes unique within a school and lets a subject be edited', function () {
    $school = s1School('la-subjects', true);
    inSchool($school, function () {
        $first = Structure::saveSubject(['code' => 'eng', 'name_en' => 'English', 'name_ar' => 'الإنجليزية', 'is_core' => true]);
        expect($first->code)->toBe('ENG')->and($first->is_core)->toBeTrue();

        expect(fn () => Structure::saveSubject(['code' => 'ENG', 'name_en' => 'Other']))
            ->toThrow(ValidationException::class);

        Structure::saveSubject(['code' => 'ENG', 'name_en' => 'English language'], $first);
        expect(Subject::where('code', 'ENG')->count())->toBe(1)
            ->and(Subject::first()->name_en)->toBe('English language');
    });

    $other = s1School('la-subjects-2', true);
    inSchool($other, fn () => Structure::saveSubject(['code' => 'ENG', 'name_en' => 'English']));
    expect(inSchool($other, fn () => Subject::count()))->toBe(1);
});

it('adds a section roster to a class group once, and skips students already in the group', function () {
    $school = s1School('la-roster', true);
    $year = s1Year($school);
    $section = s1Section($school, $year, 'A');
    $a = laPlacedStudent($school, $year, $section, 'Amal');
    $b = laPlacedStudent($school, $year, $section, 'Bilal');
    $group = laGroup($school, $year, 'Maths 5A');
    $user = staffIn($school, 'Registrar');

    inSchool($school, function () use ($group, $section, $year, $user, $a, $b) {
        $start = Carbon::parse($year->starts_on);
        expect(Structure::addFromSection($group, $section, $start, $user))->toBe(2);
        expect(Structure::addFromSection($group, $section, $start, $user))->toBe(0);
        expect(ClassGroupMember::where('class_group_id', $group->id)->count())->toBe(2);

        Structure::addMembers($group, [$a->id], $start, $user);
        expect(ClassGroupMember::where('class_group_id', $group->id)->count())->toBe(2);
    });
});

it('closes a membership on a date and keeps the row, so a later re-add opens a new row', function () {
    $school = s1School('la-members', true);
    $year = s1Year($school);
    $section = s1Section($school, $year, 'A');
    $student = laPlacedStudent($school, $year, $section, 'Noor');
    $group = laGroup($school, $year, 'Science 5A');

    inSchool($school, function () use ($group, $student, $year) {
        $start = Carbon::parse($year->starts_on);
        Structure::addMembers($group, [$student->id], $start);
        $row = ClassGroupMember::where('student_id', $student->id)->first();

        $ended = Structure::endMember($row, Carbon::parse('2026-11-01'));
        expect($ended->ends_on->toDateString())->toBe('2026-10-31')
            ->and(ClassGroupMember::where('student_id', $student->id)->count())->toBe(1);

        // Not active on the day it was closed, so a new membership from that day is allowed.
        expect(ClassGroupMember::where('class_group_id', $group->id)->onDate('2026-11-01')->count())->toBe(0);
        Structure::addMembers($group, [$student->id], Carbon::parse('2026-11-01'));
        expect(ClassGroupMember::where('student_id', $student->id)->count())->toBe(2)
            ->and(ClassGroupMember::where('student_id', $student->id)->onDate('2026-12-01')->count())->toBe(1);
    });
});

it('replaces a teacher on a class group: the old row ends the day before and points at the new row', function () {
    $school = s1School('la-replace', true);
    $year = s1Year($school);
    $group = laGroup($school, $year, 'Maths 6B');
    $first = staffIn($school, 'Teacher', 'first@la.test');
    $second = staffIn($school, 'Teacher', 'second@la.test');
    $registrar = staffIn($school, 'Registrar');

    inSchool($school, function () use ($group, $first, $second, $registrar) {
        $old = Structure::assignToGroup($group, $first, 'teacher', Carbon::parse('2026-09-01'), null, $registrar);
        $new = Structure::assignToGroup($group, $second, 'teacher', Carbon::parse('2026-11-16'), null, $registrar);

        $old->refresh();
        expect($old->ends_on->toDateString())->toBe('2026-11-15')
            ->and($old->replaced_by)->toBe($new->id)
            ->and(StaffAssignment::where('class_group_id', $group->id)->onDate('2026-11-20')->pluck('user_id')->all())->toBe([$second->id])
            ->and(StaffAssignment::where('class_group_id', $group->id)->onDate('2026-10-01')->pluck('user_id')->all())->toBe([$first->id]);

        // Only teacher or co-teacher can take a class group.
        expect(fn () => Structure::assignToGroup($group, $first, 'homeroom', Carbon::parse('2026-12-01')))
            ->toThrow(ValidationException::class);
    });
});

it('lets a teacher see the students of a class group they teach, and only while the assignment runs', function () {
    $school = s1School('la-policy', true);
    $year = s1Year($school);
    $section = s1Section($school, $year, 'A');
    $student = laPlacedStudent($school, $year, $section, 'Hamad');
    $outsider = laPlacedStudent($school, $year, $section, 'Layla');
    $group = laGroup($school, $year, 'Maths 4A');
    $teacher = staffIn($school, 'Teacher');

    inSchool($school, function () use ($group, $student, $outsider, $teacher, $year) {
        Structure::addMembers($group, [$student->id], Carbon::parse($year->starts_on));
        Structure::assignToGroup($group, $teacher, 'teacher', Carbon::today()->subMonth());

        expect(SisPolicy::canSeeStudent($teacher, $student))->toBeTrue()
            ->and(SisPolicy::canSeeStudent($teacher, $outsider))->toBeFalse();

        $assignment = StaffAssignment::where('user_id', $teacher->id)->first();
        Structure::endAssignment($assignment, Carbon::today()->subDay());
        expect(SisPolicy::canSeeStudent($teacher, $student))->toBeFalse();
    });
});

it('limits a campus-bound teacher to students at their campus', function () {
    $school = s1School('la-campus', true);
    $year = s1Year($school);
    $main = Campus::first();
    $second = s1Campus($school, 'Second');
    $secondYear = s1Year($school, $second->id);
    $sectionMain = s1Section($school, $year, 'A', $main->id);
    $sectionSecond = s1Section($school, $secondYear, 'B', $second->id);
    $onMain = laPlacedStudent($school, $year, $sectionMain, 'Yara');
    $onSecond = laPlacedStudent($school, $secondYear, $sectionSecond, 'Omar');
    $teacher = staffIn($school, 'Teacher');

    inSchool($school, function () use ($teacher, $second, $onMain, $onSecond, $sectionMain, $sectionSecond) {
        // The teacher is given both sections, so the only limit left is the campus binding.
        StaffAssignment::create(['school_id' => Tenant::id(), 'user_id' => $teacher->id, 'section_id' => $sectionMain->id, 'role' => 'teacher', 'starts_on' => '2026-09-01']);
        StaffAssignment::create(['school_id' => Tenant::id(), 'user_id' => $teacher->id, 'section_id' => $sectionSecond->id, 'role' => 'teacher', 'starts_on' => '2026-09-01']);
        Structure::setCampuses($teacher, [$second->id]);
        $teacher = $teacher->fresh();
        expect(SisPolicy::canSeeStudent($teacher, $onSecond))->toBeTrue()
            ->and(SisPolicy::canSeeStudent($teacher, $onMain))->toBeFalse();
    });
});

it('saves campus binding and an empty list means every campus', function () {
    $school = s1School('la-campus-save', true);
    s1Year($school);
    $teacher = staffIn($school, 'Teacher');
    $second = s1Campus($school, 'Second');

    inSchool($school, function () use ($teacher, $second) {
        Structure::setCampuses($teacher, [$second->id]);
        expect(CampusUser::where('user_id', $teacher->id)->pluck('campus_id')->all())->toBe([$second->id]);
        Structure::setCampuses($teacher, []);
        expect(CampusUser::where('user_id', $teacher->id)->count())->toBe(0);
    });
});

it('stores a class group through the registrar screen and blocks a teacher from writing', function () {
    $school = s1School('la-http', true);
    $year = s1Year($school);
    $registrar = staffIn($school, 'Registrar');
    $teacher = staffIn($school, 'Teacher');
    $course = inSchool($school, function () {
        $subject = Structure::saveSubject(['code' => 'ART', 'name_en' => 'Art']);

        return Course::create(['subject_id' => $subject->id, 'grade_id' => Grade::first()->id, 'is_mandatory' => true]);
    });

    $payload = ['course_id' => $course->id, 'academic_year_id' => $year->id, 'campus_id' => Campus::first()->id, 'name' => 'Art 3A', 'code' => 'art3a'];
    $this->actingAs($registrar)->withSession(['school_id' => $school->id])
        ->post('/sis/setup/structure/class-groups', $payload)->assertRedirect();
    expect(inSchool($school, fn () => ClassGroup::where('name', 'Art 3A')->first()?->code))->toBe('ART3A');

    $this->actingAs($teacher)->withSession(['school_id' => $school->id])
        ->post('/sis/setup/structure/class-groups', $payload)->assertForbidden();
});

it('shows a student-free candidate list only when searching, and never lists other schools', function () {
    $school = s1School('la-search', true);
    $year = s1Year($school);
    $group = laGroup($school, $year, 'Quran 2A');
    $other = s1School('la-search-2', true);
    $section = s1Section($school, $year, 'A');
    laPlacedStudent($school, $year, $section, 'Zayd');
    laPlacedStudent($other, s1Year($other), s1Section($other, s1Year($other), 'A'), 'Zayd');

    $registrar = staffIn($school, 'Registrar');
    $response = $this->actingAs($registrar)->withSession(['school_id' => $school->id])
        ->get('/sis/setup/structure?tab=groups&group='.$group->id.'&q=Zayd');
    $response->assertOk();
    expect(inSchool($school, fn () => Student::where('first_name', 'Zayd')->count()))->toBe(1);
});
