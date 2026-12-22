<?php

namespace App\Http\Controllers;

use App\Models\Guardian;
use App\Models\School;
use App\Services\SupportMode;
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
    public function switchSchool(Request $request, int $schoolId)
    {
        $school = School::findOrFail($schoolId);
        $user = $request->user();

        // The super admin enters any school in support mode, which is logged. Staff only switch between their own schools.
        if ($user->is_super_admin) {
            $data = $request->validate(['reason' => 'required|string|min:5|max:300']);
            SupportMode::enter($request, $user, $school, $data['reason']);

            return redirect('/')->with('success', __('platform.entered', ['school' => $school->name]));
        }

        abort_unless($user->schools()->where('schools.id', $school->id)->exists(), 404);
        abort_if($school->suspended_at !== null, 404);
        $request->session()->put('school_id', $school->id);
        $request->session()->forget('support_school_id');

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
        // The parent sign-in page is cross-school by design (see parentLogin), so the school scope is lifted and the list is
        // limited to demo schools. Only on a DEMO_MODE deployment.
        $demoSchoolIds = config('demo.enabled') ? School::where('is_demo', true)->pluck('id') : collect();
        $demoParents = $demoSchoolIds->isEmpty() ? collect() : Guardian::withoutGlobalScopes()->whereIn('school_id', $demoSchoolIds)
            ->where('is_demo', true)->where('is_primary', true)->orderBy('id')->limit(3)->get(['email', 'name'])
            ->map(fn ($g) => ['email' => $g->email, 'name' => $g->name]);

        return Inertia::render('Parent/Login', [
            'demoParents' => $demoParents->values(),
            'demoPassword' => $demoParents->isNotEmpty() ? \Database\Seeders\DemoSeeder::PASSWORD : null,
            'status' => $request?->session()?->get('status'),
            'schoolChoices' => $request?->session()?->get('schoolChoices'),
        ]);
    }

    public function parentLogin(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
            'school' => 'nullable|string|max:100',
        ]);
        $key = 'parent-login|'.Str::lower($data['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])])->onlyInput('email');
        }

        // The same email can exist in several schools. Only guardians whose password matches
        // count, so a reused password never opens a school the parent was not asked about.
        $matches = Guardian::withoutGlobalScopes()
            ->with('school:id,name,slug,suspended_at')
            ->where('email', $data['email'])
            ->get()
            ->filter(fn ($g) => $g->password && Hash::check($data['password'], $g->password))
            ->filter(fn ($g) => $g->school && $g->school->suspended_at === null)
            ->values();

        if ($data['school'] ?? null) {
            $matches = $matches->filter(fn ($g) => optional($g->school)->slug === $data['school'])->values();
        }

        if ($matches->isEmpty()) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['email' => __('auth.failed')])->onlyInput('email');
        }

        if ($matches->count() > 1) {
            // Ask the parent which school to open. Nothing is signed in yet.
            return back()->with('schoolChoices', $matches->map(fn ($g) => [
                'slug' => optional($g->school)->slug,
                'name' => optional($g->school)->name,
            ])->values())->onlyInput('email');
        }

        $guardian = $matches->first();
        RateLimiter::clear($key);
        Auth::guard('parent')->login($guardian, true);
        $request->session()->regenerate();
        $request->session()->put('school_id', $guardian->school_id);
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
