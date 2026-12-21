<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Access;
use App\Support\Tenant;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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

            $supportId = (int) request()->session()->get('support_school_id');
            $school = Tenant::school();

            if (! $supportId || ! $school || $school->id !== $supportId) {
                return null;
            }

            return in_array($ability, Access::allPermissions(), true) ? true : null;
        });
    }
}
