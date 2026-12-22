<?php

namespace App\Services\AiSales;

use App\Models\AiAction;
use App\Models\AiScheduledSend;
use App\Models\AutopilotChannel;
use App\Models\ContactPreference;
use App\Models\Inquiry;
use App\Models\Message;
use App\Services\Activities;
use App\Services\Ai;
use App\Services\Channels\Channels;
use App\Support\Tenant;

/**
 * Per lead, per channel. Turning it on for WhatsApp does nothing for email, and never spreads to another guardian
 * or a sibling's lead. Every send goes through SendPolicy first.
 */
class Autopilot
{
    public const STOP_WORDS = ['stop', 'unsubscribe', 'لا تراسلني', 'إيقاف'];
    public const HANDOVER_WORDS = ['refund', 'complaint', 'lawyer', 'discount', 'angry', 'شكوى', 'استرداد'];

    public static function enable(Inquiry $lead, string $channel, int $userId, ?string $goal = null): AutopilotChannel
    {
        $contact = $channel === 'whatsapp' ? $lead->phone : $lead->email;
        abort_if(blank($contact), 422, __('ui.autopilot.this_lead_has_no_contact', ['channel' => $channel]));
        if (! Ai::feature('autopilot')) {
            throw new \App\Exceptions\FeatureOff('autopilot');
        }

        $ch = AutopilotChannel::updateOrCreate(
            ['inquiry_id' => $lead->id, 'channel' => $channel],
            ['contact' => $contact, 'state' => 'Active', 'goal' => $goal ?? 'Book a school tour', 'followup_limit' => SendPolicy::limits()['followup_limit'],
                'followups_sent' => 0, 'enabled_by' => $userId, 'pause_reason' => null, 'expires_at' => now()->addDays(14)],
        );
        Activities::log($lead, 'system', "Autopilot switched on for {$channel}.", $userId);

        return $ch;
    }

    public static function pause(AutopilotChannel $ch, string $reason, string $state = 'Paused'): void
    {
        $ch->update(['state' => $state, 'pause_reason' => $reason]);
        AiScheduledSend::where('autopilot_channel_id', $ch->id)->where('status', 'Scheduled')->update(['status' => 'Cancelled', 'cancel_reason' => $reason]);
        $lead = Inquiry::find($ch->inquiry_id);
        if ($lead) {
            Activities::log($lead, 'system', "Autopilot ({$ch->channel}) stopped: {$reason}.", null);
        }
    }

    /** Staff reply or take over: autopilot stops for that lead's channels at once. */
    public static function takeover(Inquiry $lead, int $userId): void
    {
        foreach (AutopilotChannel::where('inquiry_id', $lead->id)->whereIn('state', ['Active', 'Needs review'])->get() as $ch) {
            self::pause($ch, 'staff_took_over', 'Handed over');
        }
    }

    /** Called for every inbound message. Opt-outs win over everything. */
    public static function inbound(Inquiry $lead, string $channel, string $text): void
    {
        $lower = mb_strtolower($text);
        $contact = $channel === 'whatsapp' ? $lead->phone : $lead->email;

        if ($contact && collect(self::STOP_WORDS)->contains(fn ($w) => str_contains($lower, $w))) {
            ContactPreference::firstOrCreate(['contact' => $contact, 'channel' => 'all'], ['kind' => 'opt_out', 'note' => 'Parent asked to stop']);
            foreach (AutopilotChannel::where('contact', $contact)->get() as $ch) {
                self::pause($ch, 'opted_out', 'Off');
            }

            return;
        }

        $lead->update(['last_parent_contact_at' => now()]);
        $ch = AutopilotChannel::where(['inquiry_id' => $lead->id, 'channel' => $channel, 'state' => 'Active'])->first();
        if ($ch && collect(self::HANDOVER_WORDS)->contains(fn ($w) => str_contains($lower, $w))) {
            self::pause($ch, 'handover_trigger', 'Needs review');
        }
    }

    /** One plan per channel: follow-ups after 1, 3 and 7 days, each valid for a limited window only. */
    public static function plan(AutopilotChannel $ch): int
    {
        $lead = Inquiry::findOrFail($ch->inquiry_id);
        $lim = SendPolicy::limits();
        $n = 0;
        foreach ([1, 3, 7] as $i => $days) {
            if ($i >= min($ch->followup_limit, $lim['followup_limit'])) {
                break;
            }
            $sendAt = now()->addDays($days)->setTimezone(Tenant::school()?->timezone ?? 'UTC')->setHour($lim['hours_start'] + 2)->setMinute(0);
            $draft = Coach::draftReply($lead, $ch->channel)['text'];
            AiScheduledSend::firstOrCreate(
                ['autopilot_channel_id' => $ch->id, 'plan_step' => $i + 1],
                ['inquiry_id' => $lead->id, 'body' => $draft, 'send_at' => $sendAt, 'valid_until' => $sendAt->copy()->addHours($lim['validity_hours'])],
            );
            $n++;
        }

        return $n;
    }

    /** Sends what is due. Re-checks the policy at send time; stale or blocked sends are cancelled with the reason. */
    public static function sendDue(): int
    {
        $sent = 0;
        foreach (AiScheduledSend::where('status', 'Scheduled')->where('send_at', '<=', now())->with('channel')->get() as $s) {
            $ch = $s->channel;
            $lead = Inquiry::find($s->inquiry_id);
            if (!$ch || !$lead) {
                continue;
            }
            if ($s->valid_until->isPast()) {
                $s->update(['status' => 'Cancelled', 'cancel_reason' => 'stale']);
                continue;
            }
            [$ok, $reason] = SendPolicy::check($ch);
            if (!$ok) {
                // Time-of-day and window blocks wait for the next run; anything else is final.
                if (!in_array($reason, ['outside_hours', 'blocked_day'], true)) {
                    $s->update(['status' => 'Blocked', 'cancel_reason' => $reason]);
                }
                continue;
            }

            $key = 'ap:'.$s->id;
            if (Message::where('idempotency_key', $key)->exists()) {
                $s->update(['status' => 'Sent']);
                continue;
            }
            $res = Channels::for($ch->channel)->send($ch->contact, $s->body, ['thread_ref' => $ch->thread_ref]);
            if (!$res['ok']) {
                $s->update(['status' => 'Blocked', 'cancel_reason' => $res['error']]);
                continue;
            }
            $action = AiAction::create(['inquiry_id' => $lead->id, 'mode' => 'autopilot', 'purpose' => 'followup', 'channel' => $ch->channel,
                'output' => $s->body, 'status' => 'sent', 'policy_version' => AiGateway::POLICY_VERSION]);
            $msg = Message::create(['channel' => $ch->channel, 'direction' => 'out', 'subject_type' => $lead->getMorphClass(), 'subject_id' => $lead->id,
                'to_address' => $ch->contact, 'body' => $s->body, 'status' => 'Sent', 'idempotency_key' => $key, 'sent_by' => 'autopilot',
                'ai_action_id' => $action->id, 'provider_message_id' => $res['provider_message_id'], 'thread_ref' => $ch->thread_ref]);
            $s->update(['status' => 'Sent', 'message_id' => $msg->id]);
            $ch->increment('followups_sent');
            $sent++;
        }

        return $sent;
    }

    /** Engine switched off: stop sending and cancel what is queued, with the reason on record. */
    public static function stopAll(string $reason = 'engine_off'): void
    {
        AiScheduledSend::where('status', 'Scheduled')->update(['status' => 'Cancelled', 'cancel_reason' => $reason]);
        AutopilotChannel::where('state', 'Active')->update(['state' => 'Paused', 'pause_reason' => $reason]);
    }
}
