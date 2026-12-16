<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdleTimeout;
use App\Http\Middleware\ResetTenant;
use App\Http\Middleware\ResolveSchool;
use App\Http\Middleware\ResolveUrlSchool;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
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
