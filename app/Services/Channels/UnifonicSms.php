<?php

namespace App\Services\Channels;

use Illuminate\Support\Facades\Http;

/**
 * Unifonic SMS driver. Needs the school's AppSid (api_key) and approved sender ID.
 * The endpoint and field names follow Unifonic's public REST send call. Not verified against a live
 * account yet: the school's test credentials are needed to confirm it end to end.
 */
class UnifonicSms implements ChannelDriver
{
    public const ENDPOINT = 'https://el.cloud.unifonic.com/rest/SMS/messages';

    public function __construct(private string $appSid, private string $senderId, private ?string $endpoint = null) {}

    public function name(): string
    {
        return 'unifonic';
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        if ($this->appSid === '' || $this->senderId === '') {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'unifonic_not_configured'];
        }

        $res = Http::asForm()->timeout(15)->post($this->endpoint ?? self::ENDPOINT, [
            'AppSid' => $this->appSid,
            'SenderID' => $this->senderId,
            'Recipient' => ltrim($to, '+'),
            'Body' => $body,
            'responseType' => 'JSON',
        ]);

        $json = $res->json() ?? [];
        $ok = $res->successful() && (($json['errorCode'] ?? null) === 'MSG-0000' || ($json['success'] ?? false) === true);

        return [
            'ok' => $ok,
            'provider_message_id' => $json['data']['MessageID'] ?? null,
            'error' => $ok ? null : ($json['errorCode'] ?? 'unifonic_http_'.$res->status()),
        ];
    }
}
