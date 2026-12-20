<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Sis\SisBackup;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Writes a backup of one school's SIS data (SIS-20). Run before a rollover or a bulk import. */
class SisBackupCommand extends Command
{
    protected $signature = 'sis:backup {school : School id or slug}';

    protected $description = 'Write a JSON backup of one school\'s SIS tables and SIS student columns to storage/app/sis-backups.';

    public function handle(): int
    {
        $school = School::query()->whereKey($this->argument('school'))->orWhere('slug', $this->argument('school'))->first();
        if (! $school) {
            $this->error('School not found.');

            return self::FAILURE;
        }
        if (! $school->sis_enabled) {
            $this->warn('SIS is off for this school. Backing up anyway, as the data stays.');
        }

        Tenant::set($school);
        $path = SisBackup::write($school);
        Tenant::clear();

        $this->info("Backup written: {$path}");

        return self::SUCCESS;
    }
}
