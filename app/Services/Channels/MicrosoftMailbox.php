<?php

namespace App\Services\Channels;

use Illuminate\Support\Facades\Http;

/** Microsoft 365 through Microsoft Graph, sending as the mailbox owner. */
class MicrosoftMailbox extends MailboxDriver
{
    public function __construct(private string $accessToken, private string $from, private string $subject = 'Message from the school') {}

    public function name(): string
    {
        return 'microsoft';
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        $message = [
            'subject' => $meta['subject'] ?? $this->subject,
            'body' => ['contentType' => 'Text', 'content' => $body],
            'toRecipients' => [['emailAddress' => ['address' => $to]]],
            'from' => ['emailAddress' => ['address' => $this->from]],
        ];
        if (!empty($meta['in_reply_to'])) {
            $message['internetMessageHeaders'] = array_values(array_filter([
                ['name' => 'In-Reply-To', 'value' => $meta['in_reply_to']],
                !empty($meta['references']) ? ['name' => 'References', 'value' => $meta['references']] : null,
            ]));
        }

        try {
            $res = Http::withToken($this->accessToken)->timeout(15)->post('https://graph.microsoft.com/v1.0/me/sendMail', ['message' => $message, 'saveToSentItems' => true]);

            return $res->successful()
                ? ['ok' => true, 'provider_message_id' => null, 'error' => null]
                : ['ok' => false, 'provider_message_id' => null, 'error' => 'microsoft_'.$res->status()];
        } catch (\Throwable) {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'microsoft_unreachable'];
        }
    }
}
