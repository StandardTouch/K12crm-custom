<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A school can run SIS alone. With its CRM switched off (by the super admin), CRM pages answer 404 and the
 * dashboard goes to SIS. Settings, security, the platform, SIS and sign-in pages stay open. Data is kept.
 */
class EnsureCrmEnabled
{
    /** First path segments that stay open with the CRM off. */
    private const OPEN = ['settings', 'security', 'platform', 'sis', 'switch-school', 'locale', 'logout', 'hooks', 'schools', 'parent', 'student', 'notifications'];

    public function handle(Request $request, Closure $next): Response
    {
        $school = Tenant::school();
        if (! $school || $school->crm_enabled) {
            return $next($request);
        }

        $path = trim(preg_replace('#^s/[^/]+#', '', $request->path()), '/');
        $first = explode('/', $path)[0] ?? '';

        if ($path === '' && $school->sis_enabled) {
            $prefix = $request->route('school') ? '/s/'.$school->slug : '';

            return redirect($prefix.'/sis');
        }

        if ($first === '' || in_array($first, self::OPEN, true)) {
            return $next($request);
        }

        abort(404);
    }
}
