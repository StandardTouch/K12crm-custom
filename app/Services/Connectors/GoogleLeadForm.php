<?php

namespace App\Services\Connectors;

use App\Models\IntegrationSetting;

/**
 * Google Ads lead form extensions. Google posts the answers in the body, with a google_key
 * that must match the one saved for the school. No second API call is needed.
 */
class GoogleLeadForm
{
    public static function keyValid(array $payload): bool
    {
        $expected = IntegrationSetting::where('service', 'lead_ads')->first()?->config['google_key'] ?? null;

        return $expected && isset($payload['google_key']) && hash_equals((string) $expected, (string) $payload['google_key']);
    }

    /** Turns the posted columns into an inquiry candidate. */
    public static function toCandidate(array $payload): array
    {
        $answers = [];
        foreach ($payload['user_column_data'] ?? [] as $col) {
            $answers[strtolower((string) ($col['column_id'] ?? ''))] = (string) ($col['string_value'] ?? '');
        }
        $first = trim(($answers['first_name'] ?? '').' '.($answers['last_name'] ?? ''));
        $extra = collect($answers)->except(['full_name', 'first_name', 'last_name', 'phone_number', 'email', 'child_name'])
            ->filter()->map(fn ($v, $k) => $k.': '.$v)->implode("\n");

        return [
            'parent_name' => $answers['full_name'] ?? ($first ?: 'Unknown parent'),
            'child_name' => $answers['child_name'] ?? 'Not given',
            'phone' => $answers['phone_number'] ?? null,
            'email' => $answers['email'] ?? null,
            'message' => trim('Google form '.($payload['form_id'] ?? '').' '.$extra),
            'utm_campaign' => isset($payload['campaign_id']) ? 'google-'.$payload['campaign_id'] : null,
        ];
    }
}
