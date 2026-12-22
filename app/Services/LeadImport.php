<?php

namespace App\Services;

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

        foreach ($rows as $n => $row) {
            $data = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $row);
            $line = $n + 2; // header is line 1

            $missing = array_values(array_filter(self::REQUIRED, fn ($k) => empty($data[$k])));
            if ($missing) {
                $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => 'Missing '.implode(', ', $missing)];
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
                $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => 'Needs a phone or an email'];
                $counts['Rejected']++;
                continue;
            }
            if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $out[] = ['line' => $line, 'status' => 'Rejected', 'reason' => 'Email is not valid'];
                $counts['Rejected']++;
                continue;
            }

            $key = ($phone ?? '').'|'.strtolower($data['email'] ?? '').'|'.strtolower($data['child_name']);
            if (isset($seenInFile[$key]) || Inquiries::findDuplicate(['phone' => $phone, 'email' => $data['email'] ?? null, 'child_name' => $data['child_name']])) {
                $out[] = ['line' => $line, 'status' => 'Duplicate', 'reason' => 'Already a lead, or repeated in this file'];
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
