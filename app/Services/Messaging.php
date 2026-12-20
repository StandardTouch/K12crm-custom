<?php

namespace App\Services;

use App\Models\Message;
use Illuminate\Database\Eloquent\Model;

/**
 * Outbound messages. Email goes to Mailpit in the demo (Laravel mail).
 * WhatsApp, SMS are fake drivers: they store the message and tick its status
 * (Sent, Delivered, Read) when simulated.
 */
class Messaging
{
    public static function send(string $channel, ?Model $subject, ?string $to, string $subjectLine, string $body, ?string $idempotencyKey = null, ?int $userId = null): ?Message
    {
        if ($idempotencyKey && Message::where('idempotency_key', $idempotencyKey)->exists()) {
            return null; // retries never send twice
        }

        // A staff message on a lead means a person has taken over: autopilot stops for that lead.
        if ($subject instanceof \App\Models\Inquiry && ($userId ?? auth('web')->id())) {
            \App\Services\AiSales\Autopilot::takeover($subject, $userId ?? auth('web')->id());
        }

        $message = Message::create([
            'channel' => $channel,
            'direction' => 'out',
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'to_address' => $to,
            'subject' => $subjectLine,
            'body' => $body,
            'status' => 'Sent',
            'idempotency_key' => $idempotencyKey,
            'user_id' => $userId ?? auth('web')->id(),
        ]);

        ReplyTasks::close($subject);

        // WhatsApp and SMS go through the school's channel driver (fake until a real account is connected).
        if (in_array($channel, ['whatsapp', 'sms'], true) && $to) {
            $res = \App\Services\Channels\Channels::for($channel)->send($to, $body);
            $message->update([
                'status' => $res['ok'] ? 'Sent' : 'Failed',
                'provider_message_id' => $res['provider_message_id'],
            ]);
        }

        return $message;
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
        if ($subject) {
            Automation::stopWaiting($subject, 'the parent replied');
        }

        return $message;
    }
}
