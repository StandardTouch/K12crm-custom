<?php

namespace App\Console\Commands;

use App\Models\EducationGroup;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Wipes only demo data (the demo education group and its schools, demo users) and reseeds. */
class DemoReset extends Command
{
    protected $signature = 'demo:reset {--force : Skip the confirmation}';

    protected $description = 'Wipe demo data and reseed it. Never touches non-demo rows.';

    public function handle(): int
    {
        if (!$this->option('force') && !$this->confirm('This wipes demo schools and demo users. Continue?', true)) {
            return self::FAILURE;
        }

        DB::transaction(function () {
            // Cascades remove each demo school's rows.
            EducationGroup::where('is_demo', true)->delete();
            User::where('is_demo', true)->delete();
        });

        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        $this->info('Demo data reset.');

        return self::SUCCESS;
    }
}
