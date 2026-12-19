<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhook;
use App\Models\WebhookEvent;
use App\Jobs\ProcessWhatsAppEvent;
use App\Services\Connectors\MetaLeadAds;
use App\Services\Connectors\MetaMessenger;
use App\Services\Connectors\MetaWhatsApp;
use App\Services\Connectors\GoogleLeadForm;
use App\Services\Connectors\SocialLeadAds;
use App\Services\LeadIntake;
use App\Services\Telephony;
use App\Models\IntegrationSetting;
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
            if ($provider === 'messenger') {
                ProcessWebhook::dispatch($event->id);
            } else {
                ProcessWhatsAppEvent::dispatch($event->id);
            }

            return 1;
        }

        return 0;
    }

    /** Messenger handshake. Same Meta app as Lead Ads, so the same verify token. */
    public function messengerVerify(Request $request, string $school)
    {
        $challenge = MetaLeadAds::verifyChallenge($request->query());

        return $challenge === null ? response('Forbidden', 403) : response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    /** Messenger text messages. Each message id is stored once; a sender's messages join one lead. */
    public function messenger(Request $request, string $school)
    {
        $raw = $request->getContent();
        if (MetaLeadAds::driver() === 'off' || ! MetaLeadAds::signatureValid($raw, $request->header('X-Hub-Signature-256'))) {
            Log::warning('messenger: signature refused', ['school' => Tenant::id()]);

            return response('Invalid signature', 403);
        }

        $queued = 0;
        foreach (MetaMessenger::parse($request->json()->all()) as $m) {
            $queued += $this->store('messenger', $m['id'], ['psid' => $m['psid'], 'text' => $m['text']]);
        }

        return response()->json(['queued' => $queued]);
    }

    /** Google Ads lead form. The key in the body must match the school's saved key. Creates a silent lead. */
    /** Snapchat and TikTok lead forms. The provider is in the URL; the secret is in the header. */
    public function socialLeads(Request $request, string $school, string $provider)
    {
        abort_unless(in_array($provider, SocialLeadAds::PROVIDERS, true), 404);
        if (!SocialLeadAds::secretValid($provider, $request->header('X-Lead-Secret'))) {
            return response('Invalid secret', 403);
        }
        $payload = $request->json()->all();
        $leadId = (string) ($payload['lead_id'] ?? '');
        if ($leadId === '') {
            return response('Missing lead_id', 422);
        }
        $event = WebhookEvent::firstOrCreate(
            ['school_id' => Tenant::id(), 'provider' => $provider.'-leads', 'external_id' => $leadId],
            ['payload' => ['form_id' => $payload['form_id'] ?? null], 'status' => 'Received'],
        );
        if (!$event->wasRecentlyCreated) {
            return response()->json(['created' => false, 'reason' => 'already received']);
        }
        $result = LeadIntake::create(SocialLeadAds::toCandidate($provider, $payload), $provider.'-lead-form');
        $event->update(['status' => 'Done', 'processed_at' => now(), 'payload' => $event->payload + ['result' => $result['skipped'] ?? ($result['duplicate'] ? 'duplicate' : 'created')]]);

        return response()->json(['created' => !$result['duplicate'] && !$result['skipped']]);
    }

    public function googleLeads(Request $request, string $school)
    {
        $payload = $request->json()->all();
        if (!GoogleLeadForm::keyValid($payload)) {
            return response('Invalid key', 403);
        }
        $leadId = (string) ($payload['lead_id'] ?? '');
        if ($leadId === '') {
            return response('Missing lead_id', 422);
        }
        $event = WebhookEvent::firstOrCreate(
            ['school_id' => Tenant::id(), 'provider' => 'google-leads', 'external_id' => $leadId],
            ['payload' => ['form_id' => $payload['form_id'] ?? null], 'status' => 'Received'],
        );
        if (!$event->wasRecentlyCreated) {
            return response()->json(['created' => false, 'reason' => 'already received']);
        }
        $result = LeadIntake::create(GoogleLeadForm::toCandidate($payload), 'google-lead-form');
        $event->update(['status' => 'Done', 'processed_at' => now(), 'payload' => $event->payload + ['result' => $result['skipped'] ?? ($result['duplicate'] ? 'duplicate' : 'created')]]);

        return response()->json(['created' => !$result['duplicate'] && !$result['skipped']]);
    }

    /** Telephony events (answered, missed, ended). Checked against the shared secret in X-Telephony-Secret. */
    public function telephony(Request $request, string $school)
    {
        $secret = IntegrationSetting::where('service', 'telephony')->first()?->config['secret'] ?? null;
        if (!$secret || !Telephony::verifySecret($request->header('X-Telephony-Secret'), $secret)) {
            return response('Forbidden', 403);
        }
        $data = $request->validate([
            'call_id' => 'required|string|max:120', 'from' => 'required|string|max:30',
            'event' => 'required|in:answered,missed,ended,recording', 'duration_s' => 'nullable|integer|min:0',
            'recording_url' => 'nullable|url|starts_with:https://|max:500',
        ]);
        if ($data['event'] === 'recording') {
            $call = Telephony::recording($data['call_id'], (string) ($data['recording_url'] ?? ''));

            return response()->json(['call' => $call?->id]);
        }
        $call = Telephony::event($data['call_id'], $data['from'], $data['event'], $data['duration_s'] ?? null);

        return response()->json(['call' => $call?->id]);
    }
}
