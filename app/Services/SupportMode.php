<?php

namespace App\Services;

use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The super admin enters a school to support it. Entering, leaving, expiry and every write made inside are logged
 * to the platform audit log. While inside, the session carries support_school_id, support_reason and
 * support_expires_at. The mode gives the super admin every permission in that school until it expires; a missing
 * expiry counts as expired. Read it only through SupportMode::active(), never from the session directly.
 * The super admin is not made a member of the school.
 */
class SupportMode
{
    public static function enter(Request $request, User $actor, School $school, string $reason): void
    {
        $expires = now()->addMinutes((int) config('session.support_minutes', 60));

        $request->session()->put('school_id', $school->id);
        $request->session()->put('support_school_id', $school->id);
        $request->session()->put('support_reason', $reason);
        $request->session()->put('support_expires_at', $expires->timestamp);

        self::record($request, $actor, 'support.enter', $school, ['reason' => $reason, 'expires_at' => $expires->toIso8601String()]);
    }

    public static function exit(Request $request, User $actor): void
    {
        $schoolId = (int) $request->session()->pull('support_school_id');
        $request->session()->forget(['school_id', 'support_reason', 'support_expires_at']);

        self::record($request, $actor, 'support.exit', $schoolId ? School::find($schoolId) : null);
    }

    /** The school the super admin may act in right now, or null when there is none or the time limit has passed. */
    public static function active(Request $request): ?int
    {
        $user = $request->user('web');
        if (! $user?->is_super_admin || ! $request->hasSession()) {
            return null;
        }

        $id = (int) $request->session()->get('support_school_id');
        $expires = (int) $request->session()->get('support_expires_at');

        return ($id && $expires > now()->timestamp) ? $id : null;
    }

    /** Ends support mode because the time limit passed. */
    public static function expire(Request $request, User $actor): void
    {
        $id = (int) $request->session()->pull('support_school_id');
        $request->session()->forget(['school_id', 'support_reason', 'support_expires_at']);

        self::record($request, $actor, 'support.expire', $id ? School::find($id) : null);
    }

    public static function record(Request $request, User $actor, string $action, ?School $school, array $details = []): void
    {
        PlatformAuditLog::create([
            'actor_id' => $actor->id,
            'action' => $action,
            'school_id' => $school?->id,
            'details' => $details ?: null,
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
