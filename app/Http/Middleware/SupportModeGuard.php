<?php

namespace App\Http\Middleware;

use App\Services\SupportMode;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends support mode once its time limit passes, and logs every change a super admin makes inside a school.
 * Runs right after IdleTimeout and before the school is resolved, so an expired session is cleared first.
 * Request bodies and query strings are never logged, because they hold personal data.
 */
class SupportModeGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');
        if (! $user?->is_super_admin || ! $request->hasSession() || ! $request->session()->has('support_school_id')) {
            return $next($request);
        }

        if (SupportMode::active($request) === null) {
            SupportMode::expire($request, $user);

            return redirect('/platform/schools')->with('error', __('platform.supportExpired'));
        }

        $supportId = (int) $request->session()->get('support_school_id');
        $reason = $request->session()->get('support_reason');
        $response = $next($request);

        if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && ! $request->is('platform/*', 'logout', 'locale/*')
            && Tenant::id() === $supportId) {
            SupportMode::record($request, $user, 'support.write', Tenant::school(), [
                'method' => $request->method(),
                'route' => $request->route()?->uri(),
                'name' => $request->route()?->getName(),
                'status' => $response->getStatusCode(),
                'reason' => $reason,
            ]);
        }

        return $response;
    }
}
