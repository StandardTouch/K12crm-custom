<?php

namespace App\Services\Channels;

use Illuminate\Support\Facades\Http;

/** Gmail API with the school's OAuth access token, sending as the mailbox owner. */
class GoogleWorkspaceMailbox extends MailboxDriver
{
    public function __construct(private string $accessToken, private string $from, private string $subject = 'Message from the school') {}

    public function name(): string
    {
        return 'google';
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        $raw = rtrim(strtr(base64_encode($this->rawMessage($to, $this->from, $meta['subject'] ?? $this->subject, $body, $meta)), '+/', '-_'), '=');
        $payload = ['raw' => $raw];
        if (!empty($meta['thread_ref'])) {
            $payload['threadId'] = $meta['thread_ref'];
        }

        try {
            $res = Http::withToken($this->accessToken)->timeout(15)->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', $payload);

            return $res->successful()
                ? ['ok' => true, 'provider_message_id' => data_get($res->json(), 'id'), 'error' => null]
                : ['ok' => false, 'provider_message_id' => null, 'error' => 'google_'.$res->status()];
        } catch (\Throwable) {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'google_unreachable'];
        }
    }
}
