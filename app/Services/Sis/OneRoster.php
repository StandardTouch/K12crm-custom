<?php

namespace App\Services\Sis;

use App\Models\Campus;
use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Section;
use App\Models\Student;
use App\Models\Grade;
use Illuminate\Support\Carbon;
use ZipArchive;

/**
 * OneRoster 1.2 CSV export (SIS-21), as one zip: orgs, academicSessions, courses, classes, users, enrollments and
 * demographics. The LMS default. Ids are stable ("sis-{school}-{type}-{id}") so a re-export updates the same rows.
 * Written to a temp file; the caller streams it and deletes it.
 */
class OneRoster
{
    public static function build(School $school): string
    {
        Sis::assertEnabled($school);
        $now = now()->toIso8601String();
        $id = fn (string $type, $key) => "sis-{$school->id}-{$type}-{$key}";
        $files = [];

        $orgs = [['sourcedId' => $id('org', 'school'), 'status' => 'active', 'dateLastModified' => $now, 'name' => $school->name, 'type' => 'school', 'identifier' => $school->slug, 'parentSourcedId' => '']];
        foreach (Campus::orderBy('id')->get() as $campus) {
            $orgs[] = ['sourcedId' => $id('org', 'campus-'.$campus->id), 'status' => 'active', 'dateLastModified' => $now, 'name' => $campus->name, 'type' => 'school', 'identifier' => '', 'parentSourcedId' => $id('org', 'school')];
        }
        $files['orgs.csv'] = $orgs;

        $files['academicSessions.csv'] = AcademicYear::orderBy('starts_on')->get()->map(fn (AcademicYear $y) => [
            'sourcedId' => $id('session', $y->id), 'status' => $y->status === 'closed' ? 'tobedeleted' : 'active', 'dateLastModified' => $now,
            'title' => $y->name, 'type' => 'year', 'startDate' => $y->starts_on->toDateString(), 'endDate' => $y->ends_on->toDateString(),
            'parentSourcedId' => '', 'schoolYear' => (string) $y->starts_on->year,
        ])->all();

        $files['courses.csv'] = Grade::orderBy('sort_order')->get()->map(fn (Grade $g) => [
            'sourcedId' => $id('course', $g->id), 'status' => 'active', 'dateLastModified' => $now, 'title' => $g->name,
            'courseCode' => 'G'.$g->sort_order, 'orgSourcedId' => $id('org', 'school'), 'schoolYearSourcedId' => '',
        ])->all();

        $files['classes.csv'] = Section::with('campus:id', 'grade:id', 'academicYear:id')->orderBy('id')->get()->map(fn (Section $s) => [
            'sourcedId' => $id('class', $s->id), 'status' => 'active', 'dateLastModified' => $now, 'title' => $s->name,
            'classCode' => $s->grade?->name.'-'.$s->name, 'classType' => 'homeroom', 'location' => '',
            'grades' => (string) $s->grade?->sort_order, 'courseSourcedId' => $id('course', $s->grade_id),
            'orgSourcedId' => $id('org', 'campus-'.$s->campus_id), 'termSourcedIds' => $id('session', $s->academic_year_id),
        ])->all();

        $students = Student::orderBy('id')->get();
        $files['users.csv'] = $students->map(fn (Student $s) => [
            'sourcedId' => $id('user', $s->id), 'status' => $s->sis_status === 'archived' ? 'tobedeleted' : 'active', 'dateLastModified' => $now,
            'enabledUser' => 'true', 'givenName' => $s->first_name, 'familyName' => $s->last_name, 'role' => 'student',
            'identifier' => $s->student_no, 'email' => '', 'orgSourcedIds' => $id('org', 'school'), 'grades' => '',
        ])->all();

        $files['enrollments.csv'] = SectionPlacement::with('student:id')->whereIn('enrollment_id', Enrollment::where('status', 'active')->select('id'))
            ->whereNull('ends_on')->orderBy('id')->get()->map(fn (SectionPlacement $p) => [
                'sourcedId' => $id('enrollment', $p->id), 'status' => 'active', 'dateLastModified' => $now,
                'classSourcedId' => $id('class', $p->section_id), 'schoolSourcedId' => $id('org', 'school'),
                'userSourcedId' => $id('user', $p->student_id), 'role' => 'student', 'primary' => 'true',
                'beginDate' => Carbon::parse($p->starts_on)->toDateString(), 'endDate' => '',
            ])->all();

        $files['demographics.csv'] = $students->map(fn (Student $s) => [
            'sourcedId' => $id('demographics', $s->id), 'status' => 'active', 'dateLastModified' => $now,
            'birthDate' => $s->date_of_birth?->toDateString(), 'sex' => $s->gender ? strtolower(substr($s->gender, 0, 1)) : '',
            'country' => $s->nationality ?? '',
        ])->all();

        $path = tempnam(sys_get_temp_dir(), 'oneroster').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            throw new \RuntimeException('Could not create the OneRoster file.');
        }
        foreach ($files as $name => $rows) {
            $stream = fopen('php://temp', 'r+');
            $headers = $rows ? array_keys($rows[0]) : [];
            if ($headers) {
                fputcsv($stream, $headers);
            }
            foreach ($rows as $row) {
                fputcsv($stream, array_values($row));
            }
            rewind($stream);
            $zip->addFromString($name, stream_get_contents($stream));
            fclose($stream);
        }
        $zip->close();

        return $path;
    }
}
