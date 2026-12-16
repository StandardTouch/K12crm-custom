<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showLogin()
    {
        return Inertia::render('Auth/Login', [
            'demoAccounts' => User::where('is_demo', true)->orderBy('id')->get(['email', 'name'])
                ->map(fn ($u) => ['email' => $u->email, 'name' => $u->name]),
        ]);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required']);

        if (!Auth::guard('web')->attempt($data, true)) {
            return back()->withErrors(['email' => 'These details do not match our records.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user = Auth::guard('web')->user();
        $first = $user->schools()->orderBy('schools.id')->first();
        if ($first) {
            $request->session()->put('school_id', $first->id);
        }

        return redirect()->intended('/');
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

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

    public function showParentLogin()
    {
        return Inertia::render('Parent/Login', [
            'demoParents' => Guardian::withoutGlobalScopes()->where('is_demo', true)->where('is_primary', true)->orderBy('id')->limit(3)->get(['email', 'name'])
                ->map(fn ($g) => ['email' => $g->email, 'name' => $g->name]),
        ]);
    }

    public function parentLogin(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required']);

        $guardian = Guardian::withoutGlobalScopes()->where('email', $data['email'])->first();
        if (!$guardian || !\Illuminate\Support\Facades\Hash::check($data['password'], $guardian->password ?? '')) {
            return back()->withErrors(['email' => 'These details do not match our records.']);
        }

        Auth::guard('parent')->login($guardian, true);
        $request->session()->regenerate();

        return redirect('/parent');
    }

    public function parentLogout(Request $request)
    {
        Auth::guard('parent')->logout();
        $request->session()->invalidate();

        return redirect('/parent/login');
    }
}
