<?php

use App\Http\Controllers\DeployController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdleTimeout;
use App\Http\Middleware\ResetTenant;
use App\Http\Middleware\ResolveSchool;
use App\Http\Middleware\ResolveUrlSchool;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Outside the web group on purpose: no session, no CSRF, no school redirects.
        then: fn () => Route::post('/api/deploy', DeployController::class),
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prependToGroup('web', ResetTenant::class);
        $middleware->web(append: [
            SetLocale::class,
            IdleTimeout::class,
            ResolveUrlSchool::class,
            HandleInertiaRequests::class,
            ResolveSchool::class,
        ]);
        $middleware->redirectGuestsTo(fn ($request) => $request->is('parent*') ? '/parent/login' : '/login');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
