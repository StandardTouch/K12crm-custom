<?php

namespace App\Http\Middleware;

use App\Models\School;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** For public school pages (/s/{school}/...). The school comes from the URL slug. */
class SetPublicSchool
{
    public function handle(Request $request, Closure $next): Response
    {
        $school = School::where('slug', $request->route('school'))->whereNull('suspended_at')->firstOrFail();
        Tenant::set($school);
        app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($school->id);
        app()->setLocale($school->default_locale);

        return $next($request);
    }
}
