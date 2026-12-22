<?php

namespace App\Console\Commands;

use App\Jobs\SendCampaignBroadcast;
use App\Models\CampaignBroadcast;
use App\Models\School;
use App\Support\Tenant;
use Illuminate\Console\Command;

/** Queues scheduled campaign broadcasts whose time has come, and resumes stuck ones. */
class SendDueBroadcasts extends Command
{
    protected $signature = 'marketing:send-broadcasts';

    protected $description = 'Send due campaign broadcasts.';

    public function handle(): int
    {
        foreach (School::withoutGlobalScopes()->where('crm_enabled', true)->get() as $school) {
            Tenant::set($school);
            try {
                CampaignBroadcast::where(fn ($w) => $w
                    ->where(fn ($a) => $a->where('status', 'scheduled')->where('send_at', '<=', now()))
                    ->orWhere(fn ($b) => $b->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(30))))
                    ->pluck('id')
                    ->each(fn ($id) => SendCampaignBroadcast::dispatch($school->id, $id));
            } finally {
                Tenant::clear();
            }
        }

        return self::SUCCESS;
    }
}
