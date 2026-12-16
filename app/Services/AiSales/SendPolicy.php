<?php

namespace App\Services\AiSales;

use App\Models\AutopilotChannel;
use App\Models\ContactPreference;
use App\Models\Inquiry;
use App\Models\Message;
use App\Services\Ai;
use App\Support\Tenant;
use Carbon\Carbon;

/**
 * The CRM's own gate for every AI send. It runs when a send is planned AND again at send time, because things change
 * between the two (a parent opts out, staff take over, the engine is switched off). The model cannot override it.
 */
class SendPolicy
{
    /** Preset, all configurable per school under settings.ai.autopilot. */
    public static function limits(): array
    {
        $school = Tenant::school();
        $own = $school?->setting('ai.autopilot', []) ?? [];

        return array_merge([
            'followup_limit' => 3,
            'hours_start' => 8,
            'hours_end' => 20,
            'blocked_days' => $school?->country === 'SA' ? [5] : [], // 5 = Friday
            'validity_hours' => 24,
        ], $own);
    }

    /** @return array{0:bool,1:?string} allowed, and the reason code when blocked */
    public static function check(AutopilotChannel $ch, ?Carbon $now = null): array
    {
        if (!Ai::feature('autopilot')) {
            return [false, 'engine_off'];
        }
        // A parent's opt-out wins over every other state, so it is checked before the channel state.
        $opt = ContactPreference::where('contact', $ch->contact)->whereIn('channel', ['all', $ch->channel])->exists();
        if ($opt) {
            return [false, 'opted_out'];
        }

        if ($ch->state !== 'Active') {
            return [false, 'state_'.str_replace(' ', '_', strtolower($ch->state))];
        }
        if ($ch->expires_at && $ch->expires_at->isPast()) {
            return [false, 'expired'];
        }
        $lim = self::limits();
        if ($ch->followups_sent >= min($ch->followup_limit, $lim['followup_limit'])) {
            return [false, 'followup_limit'];
        }

        $local = ($now ?? now())->copy()->setTimezone(Tenant::school()?->timezone ?? 'UTC');
        if ($local->hour < $lim['hours_start'] || $local->hour >= $lim['hours_end']) {
            return [false, 'outside_hours'];
        }
        if (in_array($local->dayOfWeek, $lim['blocked_days'], true)) {
            return [false, 'blocked_day'];
        }

        if ($ch->channel === 'whatsapp') {
            $lead = Inquiry::find($ch->inquiry_id);
            $inbound = Message::where('subject_type', $lead->getMorphClass())->where('subject_id', $lead->id)
                ->where('direction', 'in')->where('channel', 'whatsapp')->latest()->first();
            if (!$inbound || $inbound->created_at->lt(($now ?? now())->copy()->subHours(24))) {
                return [false, 'whatsapp_window_closed'];
            }
        }

        return [true, null];
    }
}
