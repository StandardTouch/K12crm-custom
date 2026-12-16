<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Clears the tenant at the start of each request, so nothing leaks between requests (tests, Octane). */
class ResetTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        Tenant::clear();

        return $next($request);
    }
}
