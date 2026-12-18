<?php

namespace App\Services\Connectors;

use App\Models\IntegrationSetting;
use Illuminate\Support\Facades\Http;

/**
 * Meta Lead Ads (Facebook and Instagram instant forms). The webhook only says which lead changed;
 * the lead itself is fetched from the Graph API with the school's page token.
 * Driver "fake" (default) returns a sample lead so the flow can be tested without an account.
 */
class MetaLeadAds
{
    public const GRAPH = 'https://graph.facebook.com/v21.0';

    public static function setting(): ?IntegrationSetting
    {
        return IntegrationSetting::where('service', 'lead_ads')->first();
    }

    /** "off" until the school saves the connector, so the public endpoint refuses everything by default. */
    public static function driver(): string
    {
        return self::setting()?->driver ?? 'off';
    }

    /** Checks the hub.verify_token handshake. Returns the challenge to echo, or null. */
    public static function verifyChallenge(array $query): ?string
    {
        $token = self::setting()?->config['verify_token'] ?? null;
        if (($query['hub_mode'] ?? $query['hub.mode'] ?? null) === 'subscribe'
            && $token && hash_equals((string) $token, (string) ($query['hub_verify_token'] ?? $query['hub.verify_token'] ?? ''))) {
            return (string) ($query['hub_challenge'] ?? $query['hub.challenge'] ?? '');
        }

        return null;
    }

    /** X-Hub-Signature-256 is HMAC-SHA256 of the raw body with the app secret. Fake driver accepts unsigned bodies. */
    public static function signatureValid(string $rawBody, ?string $header): bool
    {
        if (self::driver() === 'off') {
            return false;
        }
        if (self::driver() === 'fake') {
            return true;
        }
        $secret = self::setting()?->config['app_secret'] ?? null;
        if (!$secret || !$header || !str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $rawBody, $secret), $header);
    }

    /** Leadgen events in one webhook call: [leadgen_id => ['form_id' => ..., 'page_id' => ...]]. */
    public static function leadgenEvents(array $payload): array
    {
        $out = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                if (($change['field'] ?? null) === 'leadgen' && !empty($change['value']['leadgen_id'])) {
                    $out[(string) $change['value']['leadgen_id']] = [
                        'form_id' => $change['value']['form_id'] ?? null,
                        'page_id' => $change['value']['page_id'] ?? null,
                    ];
                }
            }
        }

        return $out;
    }

    /** Fetches one lead and returns its answers as name => value. */
    public static function fetchLead(string $leadgenId): array
    {
        if (self::driver() === 'fake') {
            return ['created_time' => now()->toIso8601String(), 'field_data' => [
                ['name' => 'full_name', 'values' => ['Sample Parent']],
                ['name' => 'phone_number', 'values' => ['+966 50 123 4567']],
                ['name' => 'email', 'values' => ['sample.parent@example.test']],
                ['name' => 'child_name', 'values' => ['Sample Child']],
                ['name' => 'which_grade_is_your_child_joining', 'values' => ['Grade 1']],
            ]];
        }

        $token = self::setting()?->config['access_token'] ?? null;
        $response = Http::withToken($token)->timeout(15)->get(self::GRAPH.'/'.$leadgenId, ['fields' => 'created_time,field_data']);
        $response->throw();

        return $response->json();
    }

    /** Maps the form answers to an inquiry candidate. Custom questions are kept raw in the message so no answer is lost. */
    public static function toCandidate(array $lead): array
    {
        $answers = [];
        foreach ($lead['field_data'] ?? [] as $field) {
            $answers[$field['name']] = $field['values'][0] ?? null;
        }
        $pick = fn (array $keys) => collect($keys)->map(fn ($k) => $answers[$k] ?? null)->first(fn ($v) => filled($v));

        $extra = collect($answers)->except(['full_name', 'first_name', 'last_name', 'phone_number', 'email', 'child_name'])
            ->filter(fn ($v) => filled($v))->map(fn ($v, $k) => $k.': '.$v)->implode("\n");

        return [
            'parent_name' => $pick(['full_name', 'first_name']) ?? 'Unknown parent',
            'child_name' => $pick(['child_name']) ?? 'Not given',
            'phone' => $pick(['phone_number']),
            'email' => $pick(['email']),
            'message' => $extra,
        ];
    }
}
