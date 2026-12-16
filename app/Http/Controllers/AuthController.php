<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Parent sign-in (own guard) and staff school switching. Staff sign-in, MFA and
 * password reset are handled by Fortify (see FortifyServiceProvider).
 */
class AuthController extends Controller
{
    public function switchSchool(Request $request, School $school)
    {
        abort_unless($request->user()->schools()->where('schools.id', $school->id)->exists(), 404);
        $request->session()->put('school_id', $school->id);

        return back();
    }

    public function setLocale(Request $request, string $locale)
    {
        abort_unless(in_array($locale, ['en', 'ar'], true), 404);
        $request->session()->put('locale', $locale);

        return back()->withCookie(cookie('locale', $locale, 60 * 24 * 365));
    }

    public function showParentLogin(Request $request)
    {
        return Inertia::render('Parent/Login', [
            'demoParents' => Guardian::withoutGlobalScopes()->where('is_demo', true)->where('is_primary', true)->orderBy('id')->limit(3)->get(['email', 'name'])
                ->map(fn ($g) => ['email' => $g->email, 'name' => $g->name]),
            'status' => $request?->session()?->get('status'),
        ]);
    }

    public function parentLogin(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required']);
        $key = 'parent-login|'.Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])])->onlyInput('email');
        }

        $guardian = Guardian::withoutGlobalScopes()->where('email', $data['email'])->first();
        if (!$guardian || !Hash::check($data['password'], $guardian->password ?? '')) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['email' => __('auth.failed')])->onlyInput('email');
        }

        RateLimiter::clear($key);
        Auth::guard('parent')->login($guardian, true);
        $request->session()->regenerate();
        $request->session()->put('last_active_at', now()->timestamp);

        return redirect('/parent');
    }

    public function parentLogout(Request $request)
    {
        Auth::guard('parent')->logout();
        $request->session()->invalidate();

        return redirect('/parent/login');
    }
}
