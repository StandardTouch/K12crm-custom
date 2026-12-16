<?php

namespace App\Console\Commands;

use App\Services\DemoData;
use Illuminate\Console\Command;

/** Removes demo records and keeps the school setup (schools, campuses, grades, forms, roles, settings). */
class DemoRemove extends Command
{
    protected $signature = 'demo:remove {--school= : Only this school (id or slug)} {--force : Skip the confirmation}';

    protected $description = 'Remove demo records (is_demo rows and what hangs off them). School setup is kept.';

    public function handle(): int
    {
        $schoolId = null;
        if ($ref = $this->option('school')) {
            $school = \App\Models\School::where('id', $ref)->orWhere('slug', $ref)->first();
            if (!$school) {
                $this->error('No school matches '.$ref.'.');

                return self::FAILURE;
            }
            $schoolId = $school->id;
        }

        $message = $schoolId ? 'This removes demo records in that school. School setup stays. Continue?' : 'This removes every demo record in every school. School setup stays. Continue?';
        if (!$this->option('force') && !$this->confirm($message, false)) {
            return self::FAILURE;
        }

        $counts = DemoData::remove($schoolId);
        $this->info('Demo records removed.');
        foreach ($counts as $table => $n) {
            $this->line("  {$table}: {$n}");
        }
        if (!$counts) {
            $this->line('  Nothing to remove.');
        }

        return self::SUCCESS;
    }
}
