<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Access;
use App\Support\Tenant;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $publicPath = config('app.public_path');

        if (is_string($publicPath) && $publicPath !== '') {
            $this->app->usePublicPath($publicPath);
        }
    }

    public function boot(): void
    {
        $this->rateLimits();

        // A staff member starts in their first school. Every later school switch is explicit (school URL or switcher).
        Event::listen(Login::class, function (Login $event) {
            if ($event->guard !== 'web') {
                return;
            }
            if (! $event->user->is_super_admin) {
                $event->user->forceFill(['last_login_at' => now()])->save();
            }
            $first = $event->user->schools()->orderBy('schools.id')->first();
            if ($first) {
                session(['school_id' => $first->id]);
            }
        });

        // Support mode: the super admin gets every school permission inside the school they entered, and nothing elsewhere.
        Gate::before(function ($user, string $ability) {
            if (! $user instanceof User || ! $user->is_super_admin || ! app()->bound('request') || ! request()->hasSession(true)) {
                return null;
            }

            $supportId = (int) \App\Services\SupportMode::active(request());
            $school = Tenant::school();

            if (! $supportId || ! $school || $school->id !== $supportId) {
                return null;
            }

            return in_array($ability, Access::allPermissions(), true) ? true : null;
        });
    }

    /**
     * Limits for the pages anyone can post to. Slugs, codes and user names are lower-cased in the keys,
     * because MySQL matches them in any case and a changed capital must not start a fresh count.
     * Every limit inside one limiter needs its own key.
     */
    private function rateLimits(): void
    {
        $text = fn ($value) => Str::lower(is_string($value) ? trim($value) : '');
        $slug = fn (Request $r) => $text($r->route('school'));
        $code = fn (Request $r) => $text($r->route('school')).'|'.$text($r->route('code'));

        // Inertia forms get sent back with a message; JSON callers get a plain 429.
        $back = fn (Request $r, array $headers) => $r->expectsJson()
            ? response()->json(['message' => __('public.too_many')], 429, $headers)
            : back()->with('error', __('public.too_many'));
        $json = fn (Request $r, array $headers) => response()->json(['message' => __('public.too_many')], 429, $headers);

        RateLimiter::for('public-apply', fn (Request $r) => [
            Limit::perMinute(5)->by('apply|'.$slug($r).'|'.$r->ip())->response($back),
            Limit::perHour(30)->by('apply-ip|'.$r->ip())->response($back),
        ]);

        RateLimiter::for('public-assistant', fn (Request $r) => [
            Limit::perMinute(10)->by('assist|'.$slug($r).'|'.$r->ip())->response($json),
            Limit::perHour(300)->by('assist-school|'.$slug($r))->response($json),
        ]);

        // Teacher references and alumni RSVP.
        RateLimiter::for('public-form', fn (Request $r) => Limit::perMinute(10)->by('form|'.$slug($r).'|'.$r->ip())->response($back));

        // High on purpose: one venue IP serves several tablets.
        RateLimiter::for('kiosk-capture', fn (Request $r) => Limit::perMinute(120)->by('kiosk|'.$code($r).'|'.$r->ip()));

        RateLimiter::for('kiosk-pin', fn (Request $r) => [
            Limit::perMinute(5)->by('pin|'.$code($r).'|'.$r->ip()),
            Limit::perHour(20)->by('pin-h|'.$code($r).'|'.$r->ip()),
        ]);

        // Per account, and per IP so that trying many user names is limited too.
        $signIn = fn (Request $r) => back()->withInput($r->only('school', 'username'))->withErrors(['username' => __('public.too_many')]);
        RateLimiter::for('student-login', fn (Request $r) => [
            Limit::perMinute(5)->by('student|'.$text($r->input('school')).'|'.$text($r->input('username')).'|'.$r->ip())->response($signIn),
            Limit::perMinute(20)->by('student-ip|'.$r->ip())->response($signIn),
        ]);
    }
}
