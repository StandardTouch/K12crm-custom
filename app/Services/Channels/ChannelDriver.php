<?php

namespace App\Services\Channels;

/** One way to reach a parent. The CRM sends; the AI never calls a driver directly. */
interface ChannelDriver
{
    public function name(): string;

    /** @return array{ok:bool, provider_message_id:?string, error:?string} */
    public function send(string $to, string $body, array $meta = []): array;
}
