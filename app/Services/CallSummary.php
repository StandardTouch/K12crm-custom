<?php

namespace App\Services;

use App\Models\Call;
use App\Models\Inquiry;

/**
 * Writes a short summary when a call ends. Rule-based for now (no AI key needed): who called,
 * the outcome, how long it lasted, and the next step. When an AI key is set, the Ai service can
 * replace the text later without changing the callers.
 */
class CallSummary
{
    public static function for(Call $call): string
    {
        $inquiry = $call->subject_type === (new Inquiry)->getMorphClass() && $call->subject_id
            ? Inquiry::find($call->subject_id)
            : null;

        $who = $inquiry ? ($inquiry->parent_name ?: 'a parent') : 'an unknown number';
        $length = $call->duration_s ? self::duration((int) $call->duration_s) : 'no recorded length';
        $next = match ($call->outcome) {
            'Missed' => 'Call back today. A callback task is set.',
            'Answered' => $inquiry ? 'Log the outcome and set the next follow-up.' : 'Create a lead if the caller wants a place.',
            default => 'No action needed yet.',
        };

        return "Call with {$who}: {$call->outcome}, {$length}. {$next}";
    }

    private static function duration(int $seconds): string
    {
        return $seconds >= 60 ? intdiv($seconds, 60).' min '.($seconds % 60).' s' : $seconds.' s';
    }
}
