<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\Grade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * CSV lead import: upload, preview, then confirm. Nothing is written until confirm.
 * Each row is New, Duplicate (same phone, email or child as a lead already here), or Rejected
 * (with the reason). Confirmed leads are created silently, so a bulk import never emails parents.
 * Excel (.xlsx) is not supported yet: save the sheet as CSV first.
 */
class LeadImport
{
    public const REQUIRED = ['parent_name', 'child_name'];

    /** The only columns a file may fill. Anything else (campus_id, grade_id, school ids) is ignored. */
    public const COLUMNS = ['parent_name', 'child_name', 'phone', 'email', 'child_dob', 'language', 'message', 'utm_campaign', 'grade', 'campus'];

    /** Saves the file and returns its import id. */
    public static function store(string $path, int $schoolId, string $extension = 'csv'): string
    {
        $id = Str::uuid()->toString();
        $csv = strtolower($extension) === 'xlsx' ? XlsxReader::toCsv($path) : file_get_contents($path);
        Storage::disk('local')->put("imports/{$schoolId}/{$id}.csv", $csv);

        return $id;
    }

    /** @return array{rows: array<int, array<string, mixed>>, counts: array<string, int>} */
    public static function preview(string $importId, int $schoolId): array
    {
        $rows = self::readRows($importId, $schoolId);
        $seenInFile = [];
        $out = [];
        $counts = ['New' => 0, 'Duplicate' => 0, 'Rejected' => 0];
        // Names are matched without case or spaces, so 'Grade 1 ' finds the grade named 'grade 1'.
        $grades = Grade::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower(trim($n)) => $id]);
        $campuses = Campus::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower(trim($n)) => $id]);

        foreach ($rows as $n => $row) {
            $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $row);
            $data = array_intersect_key($data, array_flip(self::COLUMNS));
            $line = $n + 2; // header is line 1

            $missing = array_values(array_filter(self::REQUIRED, fn ($k) => empty($data[$k])));
            if ($missing) {
                $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => __('lead_import.missing', ['fields' => implode(', ', $missing)])];
                $counts['Rejected']++;
                continue;
            }
            $phone = LeadIntake::normalisePhone($data['phone'] ?? null);
            if (filled($data['phone'] ?? null) && $phone === null) {
                $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => __('country_pack.import_phone_invalid')];
                $counts['Rejected']++;
                continue;
            }
            if (empty($phone) && empty($data['email'])) {
                $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => __('lead_import.needs_contact')];
                $counts['Rejected']++;
                continue;
            }
            if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => __('lead_import.bad_email')];
                $counts['Rejected']++;
                continue;
            }

            if (!empty($data['grade'])) {
                $gradeKey = mb_strtolower(trim($data['grade']));
                if (!$grades->has($gradeKey)) {
                    $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => __('lead_import.unknown_grade', ['value' => $data['grade']])];
                    $counts['Rejected']++;
                    continue;
                }
                $data['grade_id'] = $grades[$gradeKey];
            }
            if (!empty($data['campus'])) {
                $campusKey = mb_strtolower(trim($data['campus']));
                if (!$campuses->has($campusKey)) {
                    $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => __('lead_import.unknown_campus', ['value' => $data['campus']])];
                    $counts['Rejected']++;
                    continue;
                }
                $data['campus_id'] = $campuses[$campusKey];
            }
            if (!empty($data['child_dob'])) {
                $ts = strtotime($data['child_dob']);
                if ($ts === false || $ts >= strtotime('today')) {
                    $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => __('lead_import.bad_dob')];
                    $counts['Rejected']++;
                    continue;
                }
                $data['child_dob'] = date('Y-m-d', $ts);
            }
            if (isset($data['language']) && !in_array($data['language'], ['en', 'ar'], true)) {
                unset($data['language']);
            }
            unset($data['grade'], $data['campus']);

            $key = ($phone ?? '').'|'.strtolower($data['email'] ?? '').'|'.strtolower($data['child_name']);
            if (isset($seenInFile[$key]) || Inquiries::findDuplicate(['phone' => $phone, 'email' => $data['email'] ?? null, 'child_name' => $data['child_name']])) {
                $out[] = ['line' => $line, 'status' => 'Duplicate', 'reason' => __('lead_import.duplicate')];
                $counts['Duplicate']++;
                continue;
            }
            $seenInFile[$key] = true;
            $out[] = ['line' => $line, 'status' => 'New', 'reason' => null, 'data' => array_merge($data, ['phone' => $phone])];
            $counts['New']++;
        }

        return ['rows' => $out, 'counts' => $counts];
    }

    /** Creates the New rows. Rerunning the same import creates nothing twice, because the duplicate check runs again. */
    public static function confirm(string $importId, int $schoolId): array
    {
        $created = 0;
        foreach (self::preview($importId, $schoolId)['rows'] as $row) {
            if ($row['status'] !== 'New') {
                continue;
            }
            $result = LeadIntake::create($row['data'], 'import');
            $created += $result['inquiry'] && !$result['duplicate'] ? 1 : 0;
        }

        return ['created' => $created];
    }

    /** @return array<int, array<string, string>> */
    private static function readRows(string $importId, int $schoolId): array
    {
        $file = "imports/{$schoolId}/{$importId}.csv";
        abort_unless(Storage::disk('local')->exists($file), 404);
        $handle = fopen(Storage::disk('local')->path($file), 'r');
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), fgetcsv($handle) ?: []);
        $rows = [];
        while (($cells = fgetcsv($handle)) !== false) {
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $rows[] = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), null)) ?: [];
        }
        fclose($handle);

        return $rows;
    }
}
