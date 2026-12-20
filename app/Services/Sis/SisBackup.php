<?php

namespace App\Services\Sis;

use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Tenant-aware backup and restore of one school's SIS data (SIS-20 recovery).
 *
 * write() saves every sis_* table that has a school_id, plus the SIS columns of the school's students, as gzipped
 * JSON at storage/app/sis-backups/{school}/{timestamp}.json.gz. restore() reads that file back and inserts rows that
 * are missing (by id). It never deletes or overwrites a row, so a restore is additive and safe to run twice.
 */
class SisBackup
{
    /** Student columns added by SIS (nullable), kept in the backup with the student rows. */
    public const STUDENT_COLUMNS = [
        'id', 'school_id', 'family_id', 'student_no', 'first_name', 'last_name', 'first_name_ar', 'last_name_ar',
        'preferred_name', 'photo_path', 'legacy_ids', 'id_type', 'custom', 'sis_status', 'date_of_birth', 'gender',
        'nationality', 'is_demo',
    ];

    /** Writes a backup under storage/app/sis-backups/{school} and returns the full path. */
    public static function write(School $school): string
    {
        Sis::assertEnabled($school);

        $tables = [];
        foreach (self::tables() as $table) {
            $tables[$table] = DB::table($table)->where('school_id', $school->id)->orderBy('id')->get()
                ->map(fn ($row) => (array) $row)->values()->all();
        }

        $students = DB::table('students')->where('school_id', $school->id)->orderBy('id')->get(self::STUDENT_COLUMNS)
            ->map(fn ($row) => (array) $row)->values()->all();

        $payload = [
            'format' => 'sis-backup-v1',
            'school_id' => $school->id,
            'school_slug' => $school->slug,
            'created_at' => now()->toIso8601String(),
            'students' => $students,
            'tables' => $tables,
        ];

        $dir = storage_path("app/sis-backups/{$school->id}");
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir.'/'.now()->format('Ymd_His_u').'.json.gz';
        file_put_contents($path, gzencode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 6));

        return $path;
    }

    /** Reads a backup file (full path, or relative to storage/app) and returns its contents. */
    public static function read(string $path): array
    {
        $full = is_file($path) ? $path : storage_path('app/'.ltrim($path, '/'));
        if (! is_file($full)) {
            throw new RuntimeException("Backup file not found: {$path}");
        }
        $raw = file_get_contents($full);
        $json = @gzdecode($raw);
        $data = json_decode($json !== false ? $json : $raw, true);
        if (! is_array($data) || ($data['format'] ?? null) !== 'sis-backup-v1') {
            throw new RuntimeException('This file is not a SIS backup.');
        }

        return $data;
    }

    /**
     * Inserts rows from a backup that do not exist yet (matched by id). Returns the count per table. With
     * $dryRun nothing is written. Runs in one transaction.
     *
     * @return array<string, int>
     */
    public static function restore(School $school, array $data, bool $dryRun = false): array
    {
        Sis::assertEnabled($school);
        if ((int) ($data['school_id'] ?? 0) !== $school->id) {
            throw new RuntimeException('This backup belongs to a different school.');
        }

        $counts = [];
        DB::beginTransaction();
        try {
            // Parents and children are restored in one pass, so foreign key order does not matter inside the transaction.
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            self::insertMissing($data, $counts);
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
            DB::rollBack();
            throw $e;
        }

        return $counts;
    }

    /** @param array<string, int> $counts  filled in place */
    private static function insertMissing(array $data, array &$counts): void
    {
        foreach ($data['students'] ?? [] as $row) {
            if (! DB::table('students')->where('id', $row['id'])->exists()) {
                DB::table('students')->insert(array_intersect_key($row, array_flip(self::STUDENT_COLUMNS)));
                $counts['students'] = ($counts['students'] ?? 0) + 1;
            }
        }
        foreach ($data['tables'] ?? [] as $table => $rows) {
            if (! in_array($table, self::tables(), true)) {
                continue;
            }
            foreach ($rows as $row) {
                if (! DB::table($table)->where('id', $row['id'])->exists()) {
                    DB::table($table)->insert($row);
                    $counts[$table] = ($counts[$table] ?? 0) + 1;
                }
            }
        }
    }

    /** sis_* tables with a school_id column, in the order they were created (parents first). */
    public static function tables(): array
    {
        return collect(DB::select("SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'sis\\_%' ORDER BY table_name"))
            ->pluck('name')
            ->filter(fn ($t) => $t !== 'sis_sync_logs' && Schema::hasColumn($t, 'school_id'))
            ->values()
            ->all();
    }
}
