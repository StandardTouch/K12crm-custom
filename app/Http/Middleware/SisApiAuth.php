<?php

namespace App\Http\Middleware;

use App\Services\Sis\ApiKeys;
use App\Services\Sis\Sis;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer key for the CRM-to-SIS API (SIS-21). The key names one school: the request runs as that school and only
 * if SIS is on there. A wrong, revoked or unknown key gets 401 with no hint about which part was wrong.
 */
class SisApiAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = ApiKeys::find((string) $request->bearerToken());
        if (! $key) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $school = $key->school;
        if (! $school || ! Sis::enabled($school)) {
            return response()->json(['error' => 'not_found'], 404);
        }

        $key->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('sis_api_key_id', $key->id);
        Tenant::set($school);

        try {
            return $next($request);
        } finally {
            Tenant::clear();
        }
    }
}
