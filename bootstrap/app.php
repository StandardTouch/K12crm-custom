<?php

use App\Http\Controllers\DeployController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdleTimeout;
use App\Http\Middleware\ResetTenant;
use App\Http\Middleware\ResolveSchool;
use App\Http\Middleware\ResolveUrlSchool;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Inertia\Inertia;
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
        // Provider webhooks come from outside the app, so they carry no CSRF token. They are verified by signature.
        $middleware->validateCsrfTokens(except: ['s/*/hooks/*']);
        $middleware->redirectGuestsTo(fn ($request) => $request->is('parent*') ? '/parent/login' : '/login');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Friendly pages for "no access" and "AI feature off". JSON callers keep the default response.
        $exceptions->render(function (\App\Exceptions\NoAccess|\App\Exceptions\FeatureOff $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }
            $isNoAccess = $e instanceof \App\Exceptions\NoAccess;

            return Inertia::render('Errors/Locked', [
                'kind' => $isNoAccess ? 'no-access' : 'feature-off',
                'title' => null,
                'message' => null,
                'feature' => $isNoAccess ? null : $e->feature,
                'roles' => $isNoAccess ? $e->roles() : [],
                'backHref' => '/',
            ])->toResponse($request)->setStatusCode(403);
        });
    })->create();
