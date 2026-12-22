<?php

namespace App\Jobs;

use App\Models\CampaignBroadcast;
use App\Models\School;
use App\Services\Broadcasts;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Sends one campaign broadcast. Retries are safe: every recipient has an idempotency key. */
class SendCampaignBroadcast implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public int $schoolId, public int $broadcastId) {}

    public function handle(): void
    {
        $school = School::withoutGlobalScopes()->find($this->schoolId);
        if (! $school) {
            return;
        }

        // Put the previous school back afterwards: under the sync queue this runs inside a request.
        $previous = Tenant::school();
        Tenant::set($school);
        try {
            $b = CampaignBroadcast::find($this->broadcastId);
            if (! $b || ! in_array($b->status, ['scheduled', 'sending'], true)) {
                return;
            }
            $query = Broadcasts::queryFor($b->audience_id, $b->source);
            if (! $query) {
                $b->update(['status' => 'cancelled', 'note' => 'audience_missing', 'finished_at' => now()]);

                return;
            }
            $b->update(['status' => 'sending', 'started_at' => $b->started_at ?? now()]);
            $res = Broadcasts::sendTo($b->campaign, $query, $b->body, (int) $b->created_by);
            $b->update($res + ['recipients' => array_sum($res), 'status' => 'done', 'finished_at' => now()]);
        } finally {
            $previous ? Tenant::set($previous) : Tenant::clear();
        }
    }
}
