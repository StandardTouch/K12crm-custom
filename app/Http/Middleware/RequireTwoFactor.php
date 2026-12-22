<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the super admin, and school administrators of live (non-demo) schools, to the security page until
 * two-factor sign-in is confirmed. Everyone else keeps two-factor optional.
 * Set AUTH_REQUIRE_TWO_FACTOR=false in .env to switch the rule off.
 */
class RequireTwoFactor
{
    public static function requiredFor(User $user): bool
    {
        if (! config('auth.require_two_factor') || $user->two_factor_confirmed_at) {
            return false;
        }
        if ($user->is_super_admin) {
            return true;
        }

        $school = Tenant::school();

        return $school && ! $school->is_demo && $user->hasRole('School administrator');
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');
        if (! $user || ! self::requiredFor($user)) {
            return $next($request);
        }

        // Only the pages needed to turn two-factor on stay open. 'user/*' is the Fortify routes.
        if ($request->is('security', 's/*/security', 'user/*', 'two-factor-challenge', 'logout', 'login', 'locale/*', 'platform/exit')) {
            return $next($request);
        }

        return redirect('/security')->with('error', __('auth.two_factor_required'));
    }
}
