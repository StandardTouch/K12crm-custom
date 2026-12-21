<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\DocumentExpiry;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Daily: marks expired documents and sends the 60 and 14 day reminders, school by school. */
class CheckDocumentExpiry extends Command
{
    protected $signature = 'documents:expiry';

    protected $description = 'Mark expired documents and send expiry reminders';

    public function handle(): int
    {
        School::withoutGlobalScopes()->where('crm_enabled', true)->get()->each(function (School $school) {
            Tenant::set($school);
            $expired = DocumentExpiry::markExpired();
            $sent = DocumentExpiry::remind();
            $this->line("{$school->slug}: {$expired} expired, {$sent} reminders");
            Tenant::set(null);
        });

        return self::SUCCESS;
    }
}
