<?php

namespace App\Services\Channels;

/**
 * Used in a real (non-demo) school with no provider for a channel. Nothing is sent, and the
 * message is stored as "Not configured".
 */
class NullChannel implements ChannelDriver
{
    public function name(): string
    {
        return 'null';
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        return ['ok' => false, 'provider_message_id' => null, 'error' => 'not_configured'];
    }
}
