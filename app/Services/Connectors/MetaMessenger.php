<?php

namespace App\Services\Connectors;

/**
 * Messenger direct messages to a school's Facebook page. Uses the same Meta app as Lead Ads, so the
 * signature check and handshake come from MetaLeadAds. Each text message becomes (or adds to) one lead.
 */
class MetaMessenger
{
    /** @return array<int, array{id: string, psid: string, text: string}> */
    public static function parse(array $payload): array
    {
        if (($payload['object'] ?? null) !== 'page') {
            return [];
        }
        $out = [];
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['messaging'] ?? [] as $event) {
                $message = $event['message'] ?? null;
                // Skip the school's own replies (echoes) and anything without text.
                if (! $message || ! empty($message['is_echo']) || empty($message['text']) || empty($event['sender']['id']) || empty($message['mid'])) {
                    continue;
                }
                $out[] = ['id' => (string) $message['mid'], 'psid' => (string) $event['sender']['id'], 'text' => (string) $message['text']];
            }
        }

        return $out;
    }
}
