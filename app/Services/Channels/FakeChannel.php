<?php

namespace App\Services\Channels;

use Illuminate\Support\Str;

/** Default until a real account is connected. Records the send and succeeds, nothing leaves the server. */
class FakeChannel implements ChannelDriver
{
    public function name(): string
    {
        return 'fake';
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        return ['ok' => true, 'provider_message_id' => 'fake_'.Str::uuid(), 'error' => null];
    }
}
