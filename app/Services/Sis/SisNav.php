<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/** Builds the `sis` Inertia prop: whether SIS is on, and the nav entries this user can open. */
class SisNav
{
    /**
     * @return array{enabled: bool, nav: list<array{href: string, label: string}>}
     */
    public static function share(?User $user, ?School $school, string $base): array
    {
        $enabled = Sis::enabled($school);
        if (! $enabled || ! $user) {
            return ['enabled' => $enabled, 'nav' => []];
        }

        $nav = [];
        foreach (config('sis.nav', []) as [$routeName, $labelKey, $permission]) {
            $route = Route::getRoutes()->getByName($routeName);
            if (! $route || ! collect(explode('|', $permission))->contains(fn ($p) => $user->can($p))) {
                continue;
            }
            $nav[] = ['href' => $base.'/'.ltrim($route->uri(), '/'), 'label' => 'sis_nav.'.$labelKey];
        }

        return ['enabled' => true, 'nav' => $nav];
    }
}
