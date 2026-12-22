<?php

namespace App\Http\Middleware;

use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Dev and simulation routes answer 404 outside demo schools. */
class EnsureDemoSchool
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Tenant::school()?->isDemo(), 404);

        return $next($request);
    }
}
