<?php

namespace App\Services;

use App\Models\ContactPreference;
use App\Models\Message;
use App\Services\Channels\Channels;
use App\Services\Channels\FakeChannel;
use App\Services\Channels\NullChannel;
use Illuminate\Database\Eloquent\Model;

/**
 * Outbound and inbound messages.
 *
 * Statuses: Queued, Sent, Delivered, Read, Failed, Not configured, Skipped.
 * Purposes: conversation (a person replying), transactional, automated and bulk. Automated and bulk
 * messages respect opt-outs. Only conversation messages take over autopilot and close reply tasks.
 * A real school with no provider gets "Not configured"; demo schools use the fake driver.
 */
class Messaging
{
    public const CONVERSATION = 'conversation';
    public const TRANSACTIONAL = 'transactional';
    public const AUTOMATED = 'automated';
    public const BULK = 'bulk';

    public static function send(string $channel, ?Model $subject, ?string $to, string $subjectLine, string $body, ?string $idempotencyKey = null, ?int $userId = null, string $purpose = self::CONVERSATION, array $secrets = []): ?Message
    {
        if ($idempotencyKey && Message::where('idempotency_key', $idempotencyKey)->exists()) {
            return null; // retries never send twice
        }

        $actor = $userId ?? auth('web')->id();
        $external = in_array($channel, ['whatsapp', 'sms', 'email'], true);
        $status = $external ? 'Queued' : 'Sent';
        $error = null;
        if ($external && ! $to) {
            [$status, $error] = ['Failed', 'no_address'];
        } elseif ($external && in_array($purpose, [self::AUTOMATED, self::BULK], true) && self::optedOut($to, $channel)) {
            [$status, $error] = ['Skipped', 'opted_out'];
        }

        $message = Message::create([
            'channel' => $channel,
            'direction' => 'out',
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'to_address' => $to,
            'subject' => $subjectLine,
            'body' => self::stored($body, $secrets),
            'status' => $status,
            'error' => $error,
            'idempotency_key' => $idempotencyKey,
            'user_id' => $actor,
        ]);

        if ($status === 'Queued') {
            self::deliver($message, $channel, $to, $subjectLine, $body);
        }

        // A person writing on a lead means autopilot stops; a sent reply closes the reply task.
        if ($purpose === self::CONVERSATION) {
            if ($subject instanceof \App\Models\Inquiry && $actor) {
                \App\Services\AiSales\Autopilot::takeover($subject, $actor);
            }
            if ($message->status === 'Sent') {
                ReplyTasks::close($subject);
            }
        }

        return $message->fresh();
    }

    /**
     * What is kept and shown in the Inbox. Sign-in links ($secrets) go out in the message but are not stored,
     * so staff cannot open a parent's account. Demo schools keep them: nothing is mailed there.
     */
    private static function stored(string $body, array $secrets): string
    {
        return $secrets && ! \App\Support\Tenant::school()?->is_demo
            ? str_replace($secrets, __('messaging.link_hidden'), $body)
            : $body;
    }

    public static function optedOut(string $contact, string $channel): bool
    {
        return ContactPreference::where('contact', $contact)->whereIn('channel', ['all', $channel])->exists();
    }

    private static function deliver(Message $message, string $channel, string $to, string $subjectLine, string $body): void
    {
        $driver = Channels::for($channel);
        if ($driver instanceof NullChannel) {
            $message->update(['status' => 'Not configured', 'error' => 'not_configured']);

            return;
        }
        // Demo schools with no mailbox keep the message only.
        if ($channel === 'email' && $driver instanceof FakeChannel) {
            $message->update(['status' => 'Sent']);

            return;
        }
        $res = $driver->send($to, $body, ['subject' => $subjectLine]);
        $message->update([
            'status' => $res['ok'] ? 'Sent' : 'Failed',
            'provider_message_id' => $res['provider_message_id'],
            'error' => $res['ok'] ? null : mb_substr((string) ($res['error'] ?? 'provider_error'), 0, 255),
        ]);
        if (! $res['ok']) {
            \App\Services\Alerts\FailureLog::record($channel, $res['error'] ?? 'send failed', 'provider_error', ['message_id' => $message->id]);
        }
    }

    public static function receive(string $channel, ?Model $subject, ?string $from, string $body): Message
    {
        $message = Message::create([
            'channel' => $channel,
            'direction' => 'in',
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'to_address' => $from,
            'body' => $body,
            'status' => 'Read',
        ]);
        if ($subject instanceof \App\Models\Inquiry) {
            \App\Services\AiSales\Autopilot::inbound($subject, $channel, $body);
        }
        ReplyTasks::open($subject);
        CrmNotify::parentReplied($subject, $channel);
        if ($subject) {
            Automation::stopWaiting($subject, 'the parent replied');
        }

        return $message;
    }
}
