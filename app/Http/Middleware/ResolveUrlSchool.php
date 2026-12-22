<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For staff pages under /s/{school}. The school comes from the URL. The signed-in user must belong to it,
 * otherwise the answer is 404 (never a hint that the school exists). The chosen school also becomes the
 * session school, so links on the page that do not carry the slug keep working in the same school.
 */
class ResolveUrlSchool
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!self::isStaffUrl($request) || !$request->user('web')) {
            return $next($request);
        }

        $school = School::where('slug', $request->route('school'))->first();
        abort_unless($school && $request->user('web')->schools()->where('schools.id', $school->id)->exists(), 404);

        abort_if($school->suspended_at !== null && ! $request->user('web')->is_super_admin, 404);

        $request->session()->put('school_id', $school->id);
        Tenant::set($school);
        app()->setLocale($school->default_locale ?? 'en');

        return $next($request);
    }

    /** A staff page under /s/{school}: the route has a school parameter and requires staff sign-in. */
    public static function isStaffUrl(Request $request): bool
    {
        $route = $request->route();

        return $route && $route->hasParameter('school') && in_array('auth:web', $route->gatherMiddleware(), true);
    }
}
