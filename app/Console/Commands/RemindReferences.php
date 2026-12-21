<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\References;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Daily: one reminder to referees who have not answered after 5 days. */
class RemindReferences extends Command
{
    protected $signature = 'references:remind';

    protected $description = 'Remind referees who have not answered their reference request';

    public function handle(): int
    {
        School::withoutGlobalScopes()->where('crm_enabled', true)->get()->each(function (School $school) {
            Tenant::set($school);
            $this->line($school->slug.': '.References::remind().' reminder(s)');
            Tenant::set(null);
        });

        return self::SUCCESS;
    }
}
