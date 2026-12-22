<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the spatie team (= school) for role checks, and shares the school with Inertia.
 * Tenant itself is resolved lazily, so route model binding is already scoped.
 */
class ResolveSchool
{
    public function handle(Request $request, Closure $next): Response
    {
        // Someone whose every membership has been turned off is signed out on their next request.
        $user = $request->user('web');
        if ($user && ! $user->is_super_admin && ! Tenant::school() && ! $user->schools()->exists() && $user->allSchools()->exists()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('status', __('staff.accessEnded'));
        }

        if ($school = Tenant::school()) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
        }

        return $next($request);
    }
}
