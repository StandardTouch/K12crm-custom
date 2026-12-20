<?php

namespace App\Http\Middleware;

use App\Services\Sis\Sis;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every SIS route (staff, parent, student) runs this. 404 when the current school has SIS off. */
class EnsureSisEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        Sis::assertEnabled();

        return $next($request);
    }
}
