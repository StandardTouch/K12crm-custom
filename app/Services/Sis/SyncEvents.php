<?php

namespace App\Services\Sis;

use App\Models\Sis\SyncEvent;
use Closure;
use Illuminate\Database\Eloquent\Model;
use App\Support\Tenant;
use Illuminate\Support\Str;
use Throwable;

/**
 * The outbox for writes to or from outside systems (CRM, ERP, LMS, authority, messaging). Each row has an
 * idempotency key, so recording the same event twice keeps one row. retry() runs the handler registered for
 * target.action. Other lanes add handlers with handle(). A missing handler is a failed event, not a crash.
 */
class SyncEvents
{
    /** @var array<string, Closure(SyncEvent): void> */
    private static array $handlers = [];

    public static function handle(string $target, string $action, Closure $handler): void
    {
        self::$handlers["{$target}.{$action}"] = $handler;
    }

    /** Records an event once. A second call with the same key returns the first row. */
    public static function record(string $direction, string $target, string $action, array $payload, string $idempotencyKey, ?Model $subject = null, string $status = 'pending'): SyncEvent
    {
        Sis::assertEnabled();

        $existing = SyncEvent::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        return SyncEvent::create([
            'school_id' => $subject?->getAttribute('school_id') ?? Tenant::id(),
            'direction' => $direction,
            'target' => $target,
            'action' => $action,
            'idempotency_key' => $idempotencyKey,
            'status' => $status,
            'attempts' => $status === 'done' ? 1 : 0,
            'payload' => $payload,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
        ]);
    }

    /** Runs the handler again. Reuses the same row and key, so a retry never duplicates the outside write. */
    public static function retry(SyncEvent $event): SyncEvent
    {
        Sis::assertEnabled();
        $event->increment('attempts');
        $handler = self::$handlers["{$event->target}.{$event->action}"] ?? null;

        if ($handler === null) {
            $event->update(['status' => 'failed', 'last_error' => 'No handler is registered for this event yet.']);

            return $event->refresh();
        }

        try {
            $handler($event);
            $event->update(['status' => 'done', 'last_error' => null]);
        } catch (Throwable $e) {
            $event->update(['status' => 'failed', 'last_error' => Str::limit($e->getMessage(), 1000)]);
        }

        return $event->refresh();
    }
}
