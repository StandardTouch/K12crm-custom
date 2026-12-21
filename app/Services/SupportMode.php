<?php

namespace App\Services;

use App\Models\PlatformAuditLog;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The super admin enters a school to support it. Entering and leaving are both written to the platform audit log.
 * While inside, the session carries support_school_id, which gives the super admin every permission in that school
 * (see AppServiceProvider). Nothing else changes: the super admin is not made a member of the school.
 */
class SupportMode
{
    public static function enter(Request $request, User $actor, School $school): void
    {
        $request->session()->put('school_id', $school->id);
        $request->session()->put('support_school_id', $school->id);

        self::record($request, $actor, 'support.enter', $school);
    }

    public static function exit(Request $request, User $actor): void
    {
        $schoolId = (int) $request->session()->pull('support_school_id');
        $request->session()->forget('school_id');

        self::record($request, $actor, 'support.exit', $schoolId ? School::find($schoolId) : null);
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
