<?php

namespace App\Http\Controllers;

use Inertia\Inertia;

/** The signed-in user's own security settings: two-factor sign-in and password. Every user can open their own. */
class SecurityController extends Controller
{
    public function index()
    {
        $user = auth('web')->user();

        return Inertia::render('Security/Index', [
            'twoFactorEnabled' => (bool) $user->two_factor_confirmed_at,
            'twoFactorRequired' => \App\Http\Middleware\RequireTwoFactor::requiredFor($user),
            'sessionIdleMinutes' => (int) config('session.idle_minutes'),
        ]);
    }
}
