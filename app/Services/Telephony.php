<?php

namespace App\Services;

use App\Models\Call;
use App\Models\Inquiry;
use App\Models\Task;
use App\Services\Connectors\MetaWhatsApp;
use App\Support\Tenant;

/**
 * Call events from the telephony provider, grouped by the provider's call id into one call record.
 * An answered call is logged; a missed call from an unknown number becomes a silent lead and a callback task.
 * The provider is fake until a real account is connected (ZIWO is the planned first one).
 */
class Telephony
{
    /** The provider has a recording ready. The link is kept server side and streamed by the app. */
    public static function recording(string $callId, string $url): ?Call
    {
        $call = Call::where('provider_call_id', $callId)->first();
        $call?->update(['recording_path' => $url]);

        return $call;
    }

    public static function event(string $callId, string $from, string $event, ?int $durationS = null): ?Call
    {
        $e164 = LeadIntake::normalisePhone($from);
        $inquiry = $e164 ? Inquiry::where('phone', $e164)->orWhere('phone', ltrim($e164, '+'))->latest('id')->first() : null;

        $call = Call::firstOrNew(['provider_call_id' => $callId]);
        if (!$call->exists) {
            $call->fill(['school_id' => Tenant::id(), 'from_number' => $from, 'outcome' => 'Ringing', 'language' => 'en']);
        }

        switch ($event) {
            case 'answered':
                $call->outcome = 'Answered';
                break;
            case 'missed':
                $call->outcome = 'Missed';
                break;
            case 'ended':
                $call->duration_s = $durationS;
                if ($call->outcome === 'Ringing') {
                    $call->outcome = 'Missed';
                }
                break;
            default:
                return null;
        }

        if (!$inquiry && $call->outcome === 'Missed' && $e164) {
            $result = LeadIntake::create(['parent_name' => 'Caller '.substr($e164, -4), 'child_name' => 'Not given', 'phone' => $e164], 'phone-call');
            $inquiry = $result['inquiry'];
        }
        if ($inquiry) {
            $call->subject_type = $inquiry->getMorphClass();
            $call->subject_id = $inquiry->id;
        }
        if ($event === 'ended') {
            $call->summary = CallSummary::for($call);
        }
        $call->save();

        if ($inquiry && $call->outcome === 'Missed') {
            Task::firstOrCreate(
                ['subject_type' => $inquiry->getMorphClass(), 'subject_id' => $inquiry->id, 'title' => 'Call back missed call'],
                ['assignee_id' => $inquiry->assignee_id, 'due_at' => now()->addHours(2)],
            );
        }

        return $call;
    }

    public static function verifySecret(?string $header, string $secret): bool
    {
        return $header !== null && hash_equals($secret, $header);
    }
}
