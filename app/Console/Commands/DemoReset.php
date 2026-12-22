<?php

namespace App\Console\Commands;

use App\Models\EducationGroup;
use App\Models\School;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Wipes the demo education group and its schools, then reseeds them. Use demo:remove to keep the school setup. */
class DemoReset extends Command
{
    protected $signature = 'demo:reset {--force : Skip the confirmation}';

    protected $description = 'Wipe the demo schools and reseed them. Never touches non-demo schools.';

    public function handle(): int
    {
        if (!$this->option('force') && !$this->confirm('This wipes demo schools and demo users. Continue?', true)) {
            return self::FAILURE;
        }

        $live = School::whereIn('education_group_id', EducationGroup::where('is_demo', true)->pluck('id'))->where('is_demo', false)->pluck('name');
        if ($live->isNotEmpty()) {
            $this->error('Live schools sit in a demo group: '.$live->implode(', ').'. Move them to a real group on /platform/groups first.');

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
