<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

/**
 * Staff authentication: sign-in, MFA (TOTP with recovery codes), password reset and password confirmation.
 * Views are Inertia pages. Parents keep their own guard (see routes/web.php).
 */
class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Fortify::loginView(fn () => Inertia::render('Auth/Login', [
            'demoAccounts' => self::demoAccounts(),
            'demoPassword' => self::demoAccounts() ? \Database\Seeders\DemoSeeder::PASSWORD : null,
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => session('status'),
        ]));

        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('Auth/ForgotPassword'));
        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('Auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
        ]));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('Auth/TwoFactor'));
        Fortify::confirmPasswordView(fn () => Inertia::render('Auth/ConfirmPassword'));

        // Five sign-in attempts a minute per email and IP address.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(
            Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip())
        ));

        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by($request->session()->get('login.id')));
    }

    /** Demo accounts shown on the sign-in page. Only rows flagged is_demo. */
    public static function demoAccounts(): array
    {
        if (!config('demo.enabled') || !Schema::hasTable('users')) {
            return [];
        }

        return User::where('is_demo', true)
            ->whereDoesntHave('schools', fn ($q) => $q->where('schools.is_demo', false))
            ->orderBy('id')->get(['email', 'name'])
            ->map(fn ($u) => ['email' => $u->email, 'name' => $u->name])->all();
    }
}
