<?php

namespace App\Services;

use App\Models\Application;

/**
 * Enrolled-student export for government reporting. The column layout below is a placeholder
 * until the schools confirm the exact Noor / Madares upload format, so the file is named
 * "format to confirm" and the layout lives in one place to change.
 */
class GovExport
{
    /** Column key => header. Change here once the format is confirmed. */
    public const LAYOUT = [
        'student_ref' => 'Student ref',
        'student_name' => 'Student name',
        'date_of_birth' => 'Date of birth',
        'grade' => 'Grade',
        'campus' => 'Campus',
        'academic_year' => 'Academic year',
        'family' => 'Family',
    ];

    /** @return array{headers: string[], rows: array<int, array<int, string>>} */
    public static function enrolled(?int $academicYear = null): array
    {
        $query = Application::with(['student', 'grade', 'campus', 'family'])->where('stage', 'Enrolled')->orderBy('ref_no');
        if ($academicYear) {
            $query->where('academic_year', $academicYear);
        }

        $rows = $query->get()->map(fn (Application $app) => [
            $app->ref_no,
            $app->student?->fullName() ?? '',
            $app->student?->date_of_birth?->format('Y-m-d') ?? '',
            $app->grade?->name ?? '',
            $app->campus?->name ?? '',
            (string) $app->academic_year,
            $app->family?->name ?? '',
        ])->values()->all();

        return ['headers' => array_values(self::LAYOUT), 'rows' => $rows];
    }
}
