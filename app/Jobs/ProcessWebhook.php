<?php

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\Connectors\MetaLeadAds;
use App\Services\LeadIntake;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Processes one stored provider event. A repeat delivery is stored once (unique key), and a
 * finished event is skipped, so retries never create a second lead.
 */
class ProcessWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    public function __construct(public int $webhookEventId)
    {
    }

    public function handle(): void
    {
        $event = WebhookEvent::withoutGlobalScopes()->findOrFail($this->webhookEventId);
        if ($event->status === 'Done') {
            return;
        }
        $school = \App\Models\School::findOrFail($event->school_id);
        Tenant::set($school);
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($school->id);

        $event->increment('attempts');
        try {
            match ($event->provider) {
                'meta-leads' => $this->metaLead($event),
                default => throw new \RuntimeException('No handler for '.$event->provider),
            };
            $event->update(['status' => 'Done', 'processed_at' => now(), 'error' => null]);
        } catch (\Throwable $e) {
            $event->update(['status' => 'Failed', 'error' => mb_substr($e->getMessage(), 0, 900)]);
            throw $e;
        }
    }

    private function metaLead(WebhookEvent $event): void
    {
        $lead = MetaLeadAds::fetchLead($event->external_id);
        $candidate = MetaLeadAds::toCandidate($lead);
        $result = LeadIntake::create($candidate, 'meta-lead-ad');
        $event->payload = array_merge($event->payload ?? [], ['result' => $result['skipped'] ?? ($result['duplicate'] ? 'duplicate' : 'created')]);
        $event->save();
    }
}
