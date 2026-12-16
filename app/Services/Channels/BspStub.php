<?php

namespace App\Services\Channels;

/** Placeholder for a business solution provider (Unifonic, Twilio). Not connected yet, so every send is refused safely. */
class BspStub implements ChannelDriver
{
    public function __construct(private string $provider) {}

    public function name(): string
    {
        return $this->provider;
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        return ['ok' => false, 'provider_message_id' => null, 'error' => $this->provider.'_not_connected'];
    }
}
