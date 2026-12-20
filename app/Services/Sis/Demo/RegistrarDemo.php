<?php

namespace App\Services\Sis\Demo;

use App\Models\School;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\AuthoritySubmission;
use App\Models\Sis\Enrollment;
use App\Models\Sis\ImportBatch;
use App\Models\Sis\ImportRow;
use App\Models\Sis\RolloverRun;
use App\Models\Campus;
use App\Services\Sis\Rollover;
use App\Services\Sis\Sis;

/**
 * Demo for the registrar, lifecycle and import (order 70, after the students and sections). Idempotent.
 *  - a draft year 2027-28 and a draft rollover preview from the current year into it
 *  - one authority submission that was rejected, so the reconciliation can be tried
 *  - one sample import batch with a row that imported and a row that needs fixing
 */
class RegistrarDemo implements SisDemoPart
{
    public function order(): int
    {
        return 70;
    }

    public function load(School $school): void
    {
        Sis::assertEnabled($school);
        $current = Sis::currentYear();
        if (! $current) {
            return;
        }

        $next = AcademicYear::firstOrCreate(
            ['name' => '2027-2028'],
            ['school_id' => $school->id, 'starts_on' => '2027-09-01', 'ends_on' => '2028-06-30', 'status' => 'draft', 'is_demo' => true]
        );

        if (! RolloverRun::where('from_year_id', $current->id)->where('to_year_id', $next->id)->exists()) {
            Rollover::preview($current, $next);
        }

        $campus = Campus::orderBy('id')->first();
        if ($campus && ! AuthoritySubmission::where('is_demo', true)->exists()) {
            $ids = Enrollment::where('campus_id', $campus->id)->where('status', 'active')->orderBy('id')->limit(2)->pluck('id')->all();
            $submission = AuthoritySubmission::create([
                'school_id' => $school->id, 'campus_id' => $campus->id, 'authority' => 'khda', 'format_version' => 'unverified',
                'file_path' => null, 'row_count' => count($ids), 'enrollment_ids' => $ids, 'submitted_at' => now(),
                'ref' => 'DEMO-KHDA-0001', 'status' => 'rejected', 'outcome' => 'Demo: a copy of the transfer certificate is missing.',
                'discrepancy' => 'Demo: one Emirates ID does not match the registration.', 'is_demo' => true,
            ]);
            if ($ids) {
                Enrollment::whereIn('id', $ids)->update(['authority_status' => 'rejected', 'authority_ref' => $submission->ref]);
            }
        }

        if (! ImportBatch::where('is_demo', true)->exists()) {
            $dir = storage_path('app/sis-imports/'.$school->id);
            if (! is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
            $path = $dir.'/demo-students.csv';
            file_put_contents($path, "student_no,first_name,last_name,date_of_birth,family_name,guardian_name,guardian_phone\n"
                ."DEMO-IMP-1,Layla,Demo,04/05/2018,Demo family,Demo parent,0500000001\n"
                ."DEMO-IMP-2,Karim,Demo,31/02/2018,Demo family,Demo parent,0500000001\n");

            $batch = ImportBatch::create([
                'school_id' => $school->id, 'type' => 'students', 'file_name' => 'demo-students.csv', 'file_path' => $path,
                'date_format' => 'dmy', 'mapping' => ['0' => 'student_no', '1' => 'first_name', '2' => 'last_name', '3' => 'date_of_birth',
                    '4' => 'family_name', '5' => 'guardian_name', '6' => 'guardian_phone'],
                'status' => 'done', 'row_count' => 2, 'totals' => ['ok' => 1, 'error' => 1, 'skipped' => 0, 'duplicate' => 0, 'pending' => 0],
                'finished_at' => now(), 'is_demo' => true,
            ]);
            ImportRow::create(['school_id' => $school->id, 'batch_id' => $batch->id, 'row_number' => 2, 'row_hash' => hash('sha256', 'demo-1'),
                'status' => 'ok', 'data' => ['student_no' => 'DEMO-IMP-1'], 'created_ids' => []]);
            ImportRow::create(['school_id' => $school->id, 'batch_id' => $batch->id, 'row_number' => 3, 'row_hash' => hash('sha256', 'demo-2'),
                'status' => 'error', 'data' => ['student_no' => 'DEMO-IMP-2'], 'errors' => [['field' => 'date_of_birth', 'message' => 'date_of_birth is not a real date: 31/02/2018. Check the date format.']]]);
        }
    }
}
