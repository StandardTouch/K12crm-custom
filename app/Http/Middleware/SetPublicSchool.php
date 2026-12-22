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
        // The visitor's own choice wins; the school's default language is the fallback.
        $chosen = ($request->hasSession() ? $request->session()->get('locale') : null) ?? $request->cookie('locale');
        $fallback = in_array($school->default_locale, ['en', 'ar'], true) ? $school->default_locale : 'en';
        app()->setLocale(in_array($chosen, ['en', 'ar'], true) ? $chosen : $fallback);

        return $next($request);
    }
}
