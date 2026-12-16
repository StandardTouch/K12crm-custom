<?php

namespace App\Services\Channels;

use Illuminate\Support\Facades\Http;

/** WhatsApp through Meta's Cloud API directly. Needs phone_number_id and a token from the school's Meta app. */
class MetaCloudWhatsApp implements ChannelDriver
{
    public function __construct(private string $phoneNumberId, private string $token, private string $version = 'v21.0') {}

    public function name(): string
    {
        return 'meta_cloud';
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        try {
            $res = Http::withToken($this->token)->timeout(15)->post("https://graph.facebook.com/{$this->version}/{$this->phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp', 'to' => preg_replace('/\D/', '', $to), 'type' => 'text', 'text' => ['body' => $body],
            ]);
            if ($res->successful()) {
                return ['ok' => true, 'provider_message_id' => data_get($res->json(), 'messages.0.id'), 'error' => null];
            }

            return ['ok' => false, 'provider_message_id' => null, 'error' => 'meta_'.$res->status()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'meta_unreachable'];
        }
    }
}
