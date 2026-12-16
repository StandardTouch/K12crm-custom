<?php

namespace App\Services\Channels;

/** Sends one email from a school mailbox. Threading headers keep AI follow-ups in the parent's existing thread. */
abstract class MailboxDriver implements ChannelDriver
{
    /** @param  array{from:string, subject?:string, in_reply_to?:?string, references?:?string}  $meta */
    abstract public function send(string $to, string $body, array $meta = []): array;

    /** RFC 5322 message with threading headers, base64url encoded for the Gmail API. */
    protected function rawMessage(string $to, string $from, string $subject, string $body, array $meta): string
    {
        $headers = [
            'From: '.$from,
            'To: '.$to,
            'Subject: '.mb_encode_mimeheader($subject, 'UTF-8'),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];
        if (!empty($meta['in_reply_to'])) {
            $headers[] = 'In-Reply-To: '.$meta['in_reply_to'];
        }
        if (!empty($meta['references'])) {
            $headers[] = 'References: '.$meta['references'];
        }

        return implode("\r\n", $headers)."\r\n\r\n".$body;
    }
}
