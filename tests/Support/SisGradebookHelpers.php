<?php

require_once __DIR__.'/SisS1Helpers.php';

use App\Models\Sis\AcademicYear;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\Course;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\StaffAssignment;
use App\Models\Sis\Subject;
use App\Models\Sis\Term;
use App\Models\Student;
use App\Services\Sis\Grading;
use App\Models\Grade;
use Illuminate\Support\Carbon;

/** Lane C fixtures: a class group with two students, one period, a percentage scheme, and a teacher assigned to it. */
function gbFixture(bool $withPeriod = true): array
{
    $school = s1School('gb-'.random_int(1, 999999), true);
    $year = s1Year($school);
    $campus = s1MainCampus($school);
    $since = Carbon::today()->subMonth()->toDateString();

    // staffIn() clears the tenant, so the users are made first.
    $teacher = staffIn($school, 'Teacher');
    $head = staffIn($school, 'Head of department');
    $other = staffIn($school, 'Teacher', 'other-teacher@'.$school->slug.'.test');

    return inSchool($school, function () use ($school, $year, $campus, $since, $withPeriod, $teacher, $head, $other) {
        Grading::createFromPreset('percentage');
        $subject = Subject::create(['code' => 'MA', 'name_en' => 'Maths', 'name_ar' => 'رياضيات']);
        $course = Course::create(['subject_id' => $subject->id, 'grade_id' => Grade::first()->id, 'is_mandatory' => true]);
        $group = ClassGroup::create([
            'course_id' => $course->id, 'academic_year_id' => $year->id, 'campus_id' => $campus, 'name' => 'Maths 5A',
        ]);

        $term = Term::create(['academic_year_id' => $year->id, 'name' => 'Term 1', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15']);
        $period = $withPeriod ? GradingPeriod::create(['term_id' => $term->id, 'name' => 'Period 1', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15']) : null;

        $students = [];
        foreach (['Amal', 'Bilal', 'Carla'] as $i => $first) {
            [$family] = s1Family($school, 'Gb'.$first, '05'.random_int(10000000, 99999999));
            $student = s1Child($school, $family, $first, 'Gb', '2018-05-04');
            ClassGroupMember::create(['class_group_id' => $group->id, 'student_id' => $student->id, 'starts_on' => $since]);
            $students[] = $student;
        }

        StaffAssignment::create(['user_id' => $teacher->id, 'class_group_id' => $group->id, 'role' => 'teacher', 'starts_on' => $since]);

        return compact('school', 'year', 'campus', 'group', 'period', 'students', 'teacher', 'head', 'other');
    });
}

/** Two assessments in the period: quiz (weight 40, max 20) and exam (weight 60, max 100). */
function gbAssessments(array $f): array
{
    return inSchool($f['school'], function () use ($f) {
        $quiz = \App\Services\Sis\Gradebook::createAssessment($f['group'], $f['period'], ['name' => 'Quiz', 'weight' => 40, 'max_score' => 20]);
        $exam = \App\Services\Sis\Gradebook::createAssessment($f['group'], $f['period'], ['name' => 'Exam', 'weight' => 60, 'max_score' => 100]);

        return compact('quiz', 'exam');
    });
}
