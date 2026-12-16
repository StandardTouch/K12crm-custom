<?php

namespace App\Services\Channels;

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Any SMTP mailbox, through Laravel's mailer built from the school's own settings. */
class SmtpMailbox extends MailboxDriver
{
    public function __construct(private array $smtp, private string $from, private string $subject = 'Message from the school') {}

    public function name(): string
    {
        return 'smtp';
    }

    public function send(string $to, string $body, array $meta = []): array
    {
        $mailer = 'school_smtp';
        config(["mail.mailers.$mailer" => [
            'transport' => 'smtp',
            'host' => $this->smtp['host'] ?? '',
            'port' => (int) ($this->smtp['port'] ?? 587),
            'encryption' => $this->smtp['encryption'] ?? 'tls',
            'username' => $this->smtp['username'] ?? null,
            'password' => $this->smtp['password'] ?? null,
            'timeout' => 15,
        ]]);

        try {
            $id = 'smtp_'.Str::uuid();
            Mail::mailer($mailer)->raw($body, function ($m) use ($to, $meta, $id) {
                $m->from($this->from)->to($to)->subject($meta['subject'] ?? $this->subject);
                $m->getHeaders()->addIdHeader('Message-ID', $id.'@school.invalid');
                if (!empty($meta['in_reply_to'])) {
                    $m->getHeaders()->addTextHeader('In-Reply-To', $meta['in_reply_to']);
                }
                if (!empty($meta['references'])) {
                    $m->getHeaders()->addTextHeader('References', $meta['references']);
                }
            });

            return ['ok' => true, 'provider_message_id' => $id, 'error' => null];
        } catch (\Throwable) {
            return ['ok' => false, 'provider_message_id' => null, 'error' => 'smtp_failed'];
        }
    }
}
