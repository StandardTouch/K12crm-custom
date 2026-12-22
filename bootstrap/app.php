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
            \App\Http\Middleware\SupportModeGuard::class,
            ResolveUrlSchool::class,
            HandleInertiaRequests::class,
            ResolveSchool::class,
            \App\Http\Middleware\EnsureSchoolActive::class,
            \App\Http\Middleware\RequireTwoFactor::class,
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
        // Database conflicts on a form save: say what happened, in plain words, instead of "Server Error".
        // Only for form submits (not GET, not JSON), and the page the user was on stays open with the message.
        $exceptions->render(function (\Illuminate\Database\QueryException $e, Request $request) {
            if ($request->isMethod('GET') || $request->expectsJson() || ! in_array((string) $e->getCode(), ['23000'], true)) {
                return null;
            }
            $message = str_contains($e->getMessage(), 'Duplicate entry')
                ? 'That already exists. Change the name or value and try again.'
                : 'This change is linked to other records, so it cannot be saved as it is. Remove the linked records first, or ask Standard Touch for help.';

            return back()->withInput()->with('error', $message);
        });
    })->create();
