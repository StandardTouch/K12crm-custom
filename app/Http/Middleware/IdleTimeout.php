<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs staff, parents or students out after SESSION_IDLE_MINUTES without a request.
 * The last activity time lives in the session, so it works without Redis.
 */
class IdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $minutes = (int) config('session.idle_minutes', 30);
        $guard = $request->user('web') ? 'web' : ($request->user('parent') ? 'parent' : ($request->user('student') ? 'student' : null));

        if ($minutes <= 0 || !$guard || !$request->hasSession()) {
            return $next($request);
        }

        $last = (int) $request->session()->get('last_active_at', now()->timestamp);
        if (now()->timestamp - $last > $minutes * 60) {
            Auth::guard($guard)->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect(match ($guard) { 'parent' => '/parent/login', 'student' => '/student/login', default => '/login' })
                ->with('status', __('auth.idle_timeout', ['minutes' => $minutes]));
        }

        $request->session()->put('last_active_at', now()->timestamp);

        return $next($request);
    }
}
