<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhook;
use App\Models\WebhookEvent;
use App\Jobs\ProcessWhatsAppEvent;
use App\Services\Connectors\MetaLeadAds;
use App\Services\Connectors\MetaWhatsApp;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Inbound provider webhooks at /s/{school}/hooks/... Public, no login. Each call is verified before anything is stored. */
class WebhookController extends Controller
{
    public function metaLeadsVerify(Request $request, string $school)
    {
        $challenge = MetaLeadAds::verifyChallenge($request->query());

        return $challenge === null ? response('Forbidden', 403) : response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function metaLeads(Request $request, string $school)
    {
        $raw = $request->getContent();
        if (!MetaLeadAds::signatureValid($raw, $request->header('X-Hub-Signature-256'))) {
            Log::warning('meta-leads: signature refused', ['school' => Tenant::id()]);

            return response('Invalid signature', 403);
        }

        $events = MetaLeadAds::leadgenEvents($request->json()->all());
        $queued = 0;
        foreach ($events as $leadgenId => $meta) {
            $event = WebhookEvent::firstOrCreate(
                ['school_id' => Tenant::id(), 'provider' => 'meta-leads', 'external_id' => (string) $leadgenId],
                ['payload' => $meta, 'status' => 'Received'],
            );
            if ($event->wasRecentlyCreated || $event->status === 'Failed') {
                ProcessWebhook::dispatch($event->id);
                $queued++;
            }
        }

        // Always 200 once the events are stored, so Meta does not resend what is already saved.
        return response()->json(['received' => count($events), 'queued' => $queued]);
    }

    public function whatsappVerify(Request $request, string $school)
    {
        $challenge = MetaWhatsApp::verifyChallenge($request->query());

        return $challenge === null ? response('Forbidden', 403) : response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    /** Inbound messages and receipts. Each message id is stored once, so a resend never answers twice. */
    public function whatsapp(Request $request, string $school)
    {
        $raw = $request->getContent();
        if (!MetaWhatsApp::signatureValid($raw, $request->header('X-Hub-Signature-256'))) {
            Log::warning('whatsapp: signature refused', ['school' => Tenant::id()]);

            return response('Invalid signature', 403);
        }

        $parsed = MetaWhatsApp::parse($request->json()->all());
        $queued = 0;
        foreach ($parsed['messages'] as $m) {
            $queued += $this->store('whatsapp-in', $m['id'], ['kind' => 'message', 'from' => $m['from'], 'body' => $m['body']]);
        }
        foreach ($parsed['statuses'] as $s) {
            $queued += $this->store('whatsapp-status', $s['id'].':'.$s['status'], ['kind' => 'status', 'provider_id' => $s['id'], 'status' => $s['status']]);
        }

        return response()->json(['queued' => $queued]);
    }

    private function store(string $provider, string $externalId, array $payload): int
    {
        $event = WebhookEvent::firstOrCreate(
            ['school_id' => Tenant::id(), 'provider' => $provider, 'external_id' => $externalId],
            ['payload' => $payload, 'status' => 'Received'],
        );
        if ($event->wasRecentlyCreated || $event->status === 'Failed') {
            ProcessWhatsAppEvent::dispatch($event->id);

            return 1;
        }

        return 0;
    }
}
