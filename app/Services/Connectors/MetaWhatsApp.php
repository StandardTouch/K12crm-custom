<?php

namespace App\Services\Connectors;

use App\Models\IntegrationSetting;
use Illuminate\Support\Facades\Log;

/** Inbound WhatsApp messages and delivery receipts from Meta's Cloud API webhook. */
class MetaWhatsApp
{
    public static function setting(): ?IntegrationSetting
    {
        return IntegrationSetting::where('service', 'whatsapp')->first();
    }

    public static function verifyChallenge(array $query): ?string
    {
        $token = self::setting()?->config['verify_token'] ?? null;
        if (($query['hub_mode'] ?? $query['hub.mode'] ?? null) === 'subscribe'
            && $token && hash_equals((string) $token, (string) ($query['hub_verify_token'] ?? $query['hub.verify_token'] ?? ''))) {
            return (string) ($query['hub_challenge'] ?? $query['hub.challenge'] ?? '');
        }

        return null;
    }

    public static function signatureValid(string $rawBody, ?string $header): bool
    {
        $secret = self::setting()?->config['app_secret'] ?? null;
        if (!$secret || !$header || !str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $rawBody, $secret), $header);
    }

    /** @return array{messages: array<int, array{id: string, from: string, body: string}>, statuses: array<int, array{id: string, status: string}>} */
    public static function parse(array $payload): array
    {
        $out = ['messages' => [], 'statuses' => []];
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                foreach ($value['messages'] ?? [] as $m) {
                    if (($m['type'] ?? null) === 'text' && !empty($m['id'])) {
                        $out['messages'][] = ['id' => (string) $m['id'], 'from' => (string) ($m['from'] ?? ''), 'body' => (string) ($m['text']['body'] ?? '')];
                    } elseif (!empty($m['id'])) {
                        Log::info('whatsapp: non-text message skipped', ['type' => $m['type'] ?? null]);
                    }
                }
                foreach ($value['statuses'] ?? [] as $s) {
                    if (!empty($s['id']) && !empty($s['status'])) {
                        $out['statuses'][] = ['id' => (string) $s['id'], 'status' => (string) $s['status']];
                    }
                }
            }
        }

        return $out;
    }

    /** Maps Meta's receipt words to the inbox ticks. */
    public static function tick(string $metaStatus): ?string
    {
        return match ($metaStatus) {
            'sent' => 'Sent',
            'delivered' => 'Delivered',
            'read' => 'Read',
            'failed' => 'Failed',
            default => null,
        };
    }
}
