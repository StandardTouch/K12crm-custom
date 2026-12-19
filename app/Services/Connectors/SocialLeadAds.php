<?php

namespace App\Services\Connectors;

use App\Models\IntegrationSetting;

/**
 * Snapchat and TikTok lead forms. Each platform posts a lead as JSON to one school URL, with a
 * shared secret in the X-Lead-Secret header that must match the one saved for that platform.
 * Field names are read from the flat form, from user_info and from a fields list, so one mapper
 * covers the layouts. Confirm against a real lead before turning this on for a school.
 */
class SocialLeadAds
{
    public const PROVIDERS = ['snapchat', 'tiktok'];

    public static function secretValid(string $provider, ?string $header): bool
    {
        $expected = IntegrationSetting::where('service', 'lead_ads')->first()?->config[$provider.'_secret'] ?? null;

        return $expected && $header !== null && hash_equals((string) $expected, $header);
    }

    /** @return array{parent_name: string, child_name: string, phone: ?string, email: ?string, message: string, utm_campaign: ?string} */
    public static function toCandidate(string $provider, array $payload): array
    {
        $fields = [];
        foreach ([$payload, $payload['user_info'] ?? [], $payload['lead_data'] ?? []] as $source) {
            foreach ((array) $source as $k => $v) {
                if (is_scalar($v)) {
                    $fields[strtolower((string) $k)] = (string) $v;
                }
            }
        }
        foreach ($payload['fields'] ?? [] as $f) {
            if (isset($f['name'], $f['value'])) {
                $fields[strtolower((string) $f['name'])] = (string) $f['value'];
            }
        }

        $name = $fields['full_name'] ?? $fields['name'] ?? null;
        $extra = collect($fields)->except(['full_name', 'name', 'phone_number', 'phone', 'email', 'child_name', 'lead_id'])
            ->filter()->map(fn ($v, $k) => $k.': '.$v)->implode("\n");

        return [
            'parent_name' => $name ?: 'Unknown parent',
            'child_name' => $fields['child_name'] ?? 'Not given',
            'phone' => $fields['phone_number'] ?? $fields['phone'] ?? null,
            'email' => $fields['email'] ?? null,
            'message' => trim(ucfirst($provider).' lead form '.($payload['form_id'] ?? '').' '.$extra),
            'utm_campaign' => isset($payload['campaign_id']) ? $provider.'-'.$payload['campaign_id'] : null,
        ];
    }
}
