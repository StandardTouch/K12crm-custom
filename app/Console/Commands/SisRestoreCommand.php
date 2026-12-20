<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Sis\SisBackup;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Restores missing SIS rows from a backup file. Additive only: existing rows are never overwritten (SIS-20). */
class SisRestoreCommand extends Command
{
    protected $signature = 'sis:restore {school : School id or slug} {file : Backup file path} {--dry-run : Show what would be restored, write nothing}';

    protected $description = 'Restore missing SIS rows of one school from a backup written by sis:backup.';

    public function handle(): int
    {
        $school = School::query()->whereKey($this->argument('school'))->orWhere('slug', $this->argument('school'))->first();
        if (! $school) {
            $this->error('School not found.');

            return self::FAILURE;
        }

        try {
            $data = SisBackup::read((string) $this->argument('file'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        Tenant::set($school);
        try {
            $counts = SisBackup::restore($school, $data, (bool) $this->option('dry-run'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            Tenant::clear();
        }

        $this->line($this->option('dry-run') ? 'Dry run. Nothing written. Rows that would be restored:' : 'Rows restored:');
        if ($counts === []) {
            $this->line('  none (everything is already here)');
        }
        foreach ($counts as $table => $n) {
            $this->line("  {$table}: {$n}");
        }

        return self::SUCCESS;
    }
}
