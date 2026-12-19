<?php

namespace App\Services\Channels;

use Illuminate\Support\Facades\Http;

/**
 * WhatsApp through Twilio's Messages API. Needs the account SID, auth token and a WhatsApp-enabled sender
 * number. Outside the 24-hour customer window only approved templates are delivered, and that rule is enforced by
 * the message template layer, not here.
 */
class TwilioWhatsApp implements ChannelDriver
{
    public const ENDPOINT = 'https://api.twilio.com/2010-04-01/Accounts/%s/Messages.json';

    public function __construct(private string $accountSid, private string $authToken, private string $from, private ?string $endpoint = null) {}

    public function name(): string
    {
        return 'twilio';
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        if ($this->accountSid === '' || $this->authToken === '' || $this->from === '') {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'twilio_not_configured'];
        }

        try {
            $url = $this->endpoint ?? sprintf(self::ENDPOINT, $this->accountSid);
            $res = Http::withBasicAuth($this->accountSid, $this->authToken)->asForm()->timeout(15)->post($url, [
                'To' => 'whatsapp:'.$this->e164($to),
                'From' => 'whatsapp:'.$this->e164($this->from),
                'Body' => $body,
            ]);

            if ($res->successful()) {
                return ['ok' => true, 'provider_message_id' => $res->json('sid'), 'error' => null];
            }

            // Twilio returns its own error code, for example 21211 for an invalid number.
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'twilio_'.($res->json('code') ?? $res->status())];
        } catch (\Throwable $e) {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'twilio_unreachable'];
        }
    }

    private function e164(string $number): string
    {
        return '+'.preg_replace('/\D/', '', $number);
    }
}
