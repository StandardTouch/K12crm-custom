<?php

namespace App\Services\Alerts;

use App\Models\AiAction;
use App\Models\FailureEvent;
use App\Models\School;
use App\Models\SystemAlert;
use App\Models\User;
use App\Notifications\SystemAlertNotification;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Opens and closes school alerts. One open alert per school and type. Admins and super admins are told when one opens.
 * Thresholds: 3 failures in an hour (channel level, never per parent), quiet for 2 hours to close, 7 idle days.
 * Channel failures go to school administrators and super admins. Idle schools go to super admins only.
 */
class AlertCheck
{
    public const FAILURES_TO_OPEN = 3;
    public const WINDOW_MINUTES = 60;
    public const QUIET_MINUTES = 120;
    public const IDLE_DAYS = 7;

    /** @return array<string, int> counts of opened and closed alerts */
    public static function run(): array
    {
        $counts = ['opened' => 0, 'closed' => 0];

        School::withoutGlobalScopes()->get()->each(function (School $school) use (&$counts) {
            foreach (['email', 'sms', 'whatsapp'] as $kind) {
                self::channel($school, $kind, $counts);
            }
            self::ai($school, $counts);
            self::idle($school, $counts);
        });

        return $counts;
    }

    private static function channel(School $school, string $kind, array &$counts): void
    {
        $type = $kind.'_failing';
        $recent = FailureEvent::where('school_id', $school->id)->where('kind', $kind)
            ->where('created_at', '>=', now()->subMinutes(self::WINDOW_MINUTES))->count();

        if ($recent >= self::FAILURES_TO_OPEN) {
            self::open($school, $type, "{$recent} failed sends in the last hour", $counts);
        } else {
            self::closeIfQuiet($school, $type, $kind, $counts);
        }
    }

    private static function ai(School $school, array &$counts): void
    {
        $recent = FailureEvent::where('school_id', $school->id)->where('kind', 'ai')
            ->where('created_at', '>=', now()->subMinutes(self::WINDOW_MINUTES));

        $credit = (clone $recent)->whereIn('reason', ['no_credit', 'bad_key', 'no_key'])->exists();

        if ($credit) {
            self::open($school, 'ai_credit_low', 'The AI provider reports no credit or a bad key.', $counts);
        } else {
            self::closeIfQuiet($school, 'ai_credit_low', 'ai', $counts);
        }

        if ((clone $recent)->count() >= self::FAILURES_TO_OPEN) {
            self::open($school, 'ai_not_working', 'AI calls are failing.', $counts);
        } else {
            self::closeIfQuiet($school, 'ai_not_working', 'ai', $counts);
        }
    }

    private static function idle(School $school, array &$counts): void
    {
        $userIds = DB::table('school_user')->where('school_id', $school->id)->pluck('user_id');
        if ($userIds->isEmpty()) {
            return; // no staff yet, the tenant health view already flags that
        }

        // Only a school that has signed in before can go idle. A new school that nobody has used yet is not an alert.
        $lastLogin = User::whereIn('id', $userIds)->max('last_login_at');
        $idle = $lastLogin && \Carbon\Carbon::parse($lastLogin)->lt(now()->subDays(self::IDLE_DAYS));

        if ($idle) {
            // Idle schools go to the super admin only.
            self::open($school, 'school_idle', 'No staff sign-in for '.self::IDLE_DAYS.' days.', $counts, onlySuperAdmins: true);
        } else {
            self::close($school, 'school_idle', $counts);
        }
    }

    private static function closeIfQuiet(School $school, string $type, string $kind, array &$counts): void
    {
        $lastFailure = FailureEvent::where('school_id', $school->id)->where('kind', $kind)->max('created_at');
        if (! $lastFailure || \Carbon\Carbon::parse($lastFailure)->lt(now()->subMinutes(self::QUIET_MINUTES))) {
            self::close($school, $type, $counts);
        }
    }

    private static function open(School $school, string $type, string $detail, array &$counts, bool $onlySuperAdmins = false): void
    {
        if (SystemAlert::where('school_id', $school->id)->where('type', $type)->where('status', SystemAlert::OPEN)->exists()) {
            SystemAlert::where('school_id', $school->id)->where('type', $type)->where('status', SystemAlert::OPEN)->update(['detail' => $detail]);

            return;
        }

        $alert = SystemAlert::create([
            'school_id' => $school->id,
            'type' => $type,
            'status' => SystemAlert::OPEN,
            'detail' => $detail,
            'opened_at' => now(),
        ]);
        $counts['opened']++;

        $people = $onlySuperAdmins ? User::where('is_super_admin', true)->get() : self::recipients($school);
        foreach ($people as $user) {
            $user->notify(new SystemAlertNotification($alert, $school));
        }
    }

    private static function close(School $school, string $type, array &$counts): void
    {
        $n = SystemAlert::where('school_id', $school->id)->where('type', $type)->where('status', SystemAlert::OPEN)
            ->update(['status' => SystemAlert::CLOSED, 'closed_at' => now()]);
        $counts['closed'] += $n;
    }

    /** School administrators of the school, plus every super admin. */
    public static function recipients(School $school): \Illuminate\Support\Collection
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);

        $admins = User::whereIn('id', DB::table('school_user')->where('school_id', $school->id)->pluck('user_id'))
            ->get()
            ->filter(fn (User $u) => $u->hasRole('School administrator'));

        $supers = User::where('is_super_admin', true)->get();

        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        return $admins->merge($supers)->unique('id')->values();
    }
}
