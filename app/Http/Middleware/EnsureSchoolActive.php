<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out staff, parents and students of a suspended school. Guests and the super admin pass through. */
class EnsureSchoolActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $school = Tenant::school();
        if (! $school || ! $school->suspended_at || auth('web')->user()?->is_super_admin) {
            return $next($request);
        }

        // Public pages of the school are refused by SetPublicSchool, so only signed-in people need handling.
        $guards = array_filter(['web', 'parent', 'student'], fn ($g) => Auth::guard($g)->check());
        if (! $guards) {
            return $next($request);
        }
        foreach ($guards as $guard) {
            Auth::guard($guard)->logout();
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $to = $request->is('parent*') ? '/parent/login' : ($request->is('student*') ? '/student/login' : '/login');

        return redirect($to)->with('error', __('platform.schoolSuspendedNotice'));
    }
}
