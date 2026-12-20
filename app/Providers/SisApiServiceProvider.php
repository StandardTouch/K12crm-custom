<?php

namespace App\Providers;

use App\Http\Middleware\SisApiAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\ServiceProvider;

/** Loads the CRM-to-SIS API (routes/sis/api/*.php) under /api/sis/v1 with key auth and a rate limit (SIS-21). */
class SisApiServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('sis-api', fn (Request $request) => Limit::perMinute(120)
            ->by('sis-api:'.($request->attributes->get('sis_api_key_id') ?: $request->ip())));

        foreach (glob(base_path('routes/sis/api/*.php')) ?: [] as $file) {
            Route::prefix('api/sis/v1')
                ->middleware([SisApiAuth::class, 'throttle:sis-api'])
                ->name('api.sis.')
                ->group($file);
        }
    }
}
