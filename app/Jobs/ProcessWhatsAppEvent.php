<?php

namespace App\Jobs;

use App\Models\Inquiry;
use App\Services\AiWhatsAppReplies;
use App\Models\Message;
use App\Models\School;
use App\Models\WebhookEvent;
use App\Services\Connectors\MetaWhatsApp;
use App\Services\LeadIntake;
use App\Services\Messaging;
use App\Support\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Handles one inbound WhatsApp message (stored once per message id) or one delivery receipt. */
class ProcessWhatsAppEvent implements ShouldQueue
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
        Tenant::set(School::findOrFail($event->school_id));
        $event->increment('attempts');

        try {
            if (($event->payload['kind'] ?? null) === 'status') {
                $this->receipt($event);
            } else {
                $this->inbound($event);
            }
            $event->update(['status' => 'Done', 'processed_at' => now(), 'error' => null]);
        } catch (\Throwable $e) {
            $event->update(['status' => 'Failed', 'error' => mb_substr($e->getMessage(), 0, 900)]);
            throw $e;
        }
    }

    private function receipt(WebhookEvent $event): void
    {
        $tick = MetaWhatsApp::tick($event->payload['status'] ?? '');
        if ($tick) {
            Message::where('provider_message_id', $event->payload['provider_id'])->update(['status' => $tick]);
        }
    }

    private function inbound(WebhookEvent $event): void
    {
        $from = (string) ($event->payload['from'] ?? '');
        $e164 = LeadIntake::normalisePhone($from);
        $inquiry = $e164
            ? Inquiry::where('phone', $e164)->orWhere('phone', ltrim($e164, '+'))->latest('id')->first()
            : null;

        $known = (bool) $inquiry;
        if (!$inquiry) {
            // A stranger who writes in becomes a silent lead. No reply is sent automatically.
            $result = LeadIntake::create([
                'parent_name' => 'WhatsApp contact '.substr($from, -4),
                'child_name' => 'Not given',
                'phone' => $from,
                'message' => (string) ($event->payload['body'] ?? ''),
            ], 'whatsapp');
            $inquiry = $result['inquiry'];
        }

        if ($inquiry) {
            $message = Messaging::receive('whatsapp', $inquiry, $from, (string) ($event->payload['body'] ?? ''));
            // Only families who were already known get an after-hours AI answer (strangers stay silent).
            if ($known) {
                AiWhatsAppReplies::maybeReply($message, $inquiry);
            }
        }
    }
}
