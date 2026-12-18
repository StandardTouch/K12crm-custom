<?php

namespace App\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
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
            $first = $event->user->schools()->orderBy('schools.id')->first();
            if ($first) {
                session(['school_id' => $first->id]);
            }
        });
    }
}
