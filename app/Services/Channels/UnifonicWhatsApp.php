<?php

namespace App\Services\Channels;

use Illuminate\Support\Facades\Http;

/**
 * WhatsApp through Unifonic's business messaging API. Needs the school's AppSid and approved WhatsApp sender.
 * [assumed] The endpoint and field names are Unifonic's documented REST pattern, not yet checked against a live
 * account. The school's test credentials are needed to confirm the payload end to end. Set `endpoint` in the
 * whatsapp settings to override the default.
 */
class UnifonicWhatsApp implements ChannelDriver
{
    public const ENDPOINT = 'https://el.cloud.unifonic.com/rest/WhatsApp/messages';

    public function __construct(private string $appSid, private string $sender, private ?string $endpoint = null) {}

    public function name(): string
    {
        return 'unifonic';
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        if ($this->appSid === '' || $this->sender === '') {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'unifonic_not_configured'];
        }

        try {
            $res = Http::asForm()->timeout(15)->post($this->endpoint ?? self::ENDPOINT, [
                'AppSid' => $this->appSid,
                'SenderID' => $this->sender,
                'Recipient' => ltrim(preg_replace('/\D/', '', $to), '+'),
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
        } catch (\Throwable $e) {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'unifonic_unreachable'];
        }
    }
}
