<?php

namespace App\Services\Alerts;

use App\Models\FailureEvent;
use App\Support\Tenant;

/** Records a send or AI failure for the current school, so the alert check can count them. */
class FailureLog
{
    public static function record(string $kind, ?string $error, ?string $reason = null, array $context = [], ?int $schoolId = null): void
    {
        $schoolId ??= Tenant::school()?->id;
        if (! $schoolId) {
            return;
        }

        FailureEvent::create([
            'school_id' => $schoolId,
            'kind' => $kind,
            'reason' => $reason,
            'error' => $error ? mb_substr($error, 0, 255) : null,
            'context' => $context ?: null,
            'created_at' => now(),
        ]);
    }

    /** Maps an HTTP status from a model provider to a short reason. */
    public static function aiReason(?int $status, ?string $body = null): string
    {
        $text = mb_strtolower((string) $body);
        if ($status === 402 || str_contains($text, 'credit') || str_contains($text, 'insufficient') || str_contains($text, 'quota')) {
            return 'no_credit';
        }

        return match (true) {
            $status === 401 || $status === 403 => 'bad_key',
            $status === 429 => 'rate_limited',
            $status === null || $status >= 500 => 'provider_down',
            default => 'other',
        };
    }
}
