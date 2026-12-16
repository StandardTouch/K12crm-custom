<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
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
        if ($school = Tenant::school()) {
            app(PermissionRegistrar::class)->setPermissionsTeamId($school->id);
        }

        return $next($request);
    }
}
