<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * StandardTouch super admin (the SaaS operator). Flag only: it gives no school data access.
 * Anyone else gets 403.
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user('web')?->is_super_admin, 403);

        return $next($request);
    }
}
