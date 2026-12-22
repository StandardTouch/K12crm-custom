<?php

namespace App\Http\Middleware;

use App\Http\Controllers\SettingsController;
use App\Http\Middleware\ResolveUrlSchool;
use App\Models\School;
use App\Services\Sis\SisNav;
use App\Support\Access;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user('web');
        $guardian = $request->user('parent');
        $school = Tenant::school();

        return [
            ...parent::share($request),
            // Read late: public pages set the school's language after this middleware runs.
            'locale' => fn () => app()->getLocale(),
            'dir' => fn () => app()->getLocale() === 'ar' ? 'rtl' : 'ltr',
            'auth' => [
                'user' => $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'roles' => $user->getRoleNames()->values(), 'is_super_admin' => (bool) $user->is_super_admin] : null,
                'guardian' => $guardian ? ['id' => $guardian->id, 'name' => $guardian->name, 'family' => $guardian->family?->name] : null,
                'can' => $user && $school ? collect(Access::allPermissions())->mapWithKeys(fn ($p) => [$p => $user->can($p)])->all() : [],
            ],
            'alerts' => [
                'unread' => $user ? $user->schoolNotifications()->whereNull('read_at')->count() : 0,
            ],
            'school' => $school ? [
                'id' => $school->id,
                'name' => $school->name,
                'slug' => $school->slug,
                'currency' => $school->currency,
                'decimals' => \App\Support\Money::decimals($school->currency),
                'theme' => $school->theme,
                'themeColors' => SettingsController::THEMES[$school->theme] ?? SettingsController::THEMES['standard'],
                'logo' => $school->logo_path,
                'isDemo' => (bool) $school->is_demo,
                'crmEnabled' => (bool) $school->crm_enabled,
                'tagline' => $school->tagline,
                'timezone' => $school->timezone,
                'country' => $school->country,
                'yearFormat' => \App\Support\YearLabel::formatOf($school),
            ] : null,
            'schools' => $user ? ($user->is_super_admin
                ? \App\Models\School::orderBy('name')->get(['id', 'name', 'slug'])
                : $user->schools()->whereNull('schools.suspended_at')->orderBy('name')->get(['schools.id', 'schools.name', 'schools.slug'])) : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'inviteLink' => fn () => $request->session()->get('inviteLink'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            'schoolBase' => $school && ResolveUrlSchool::isStaffUrl($request) ? '/s/'.$school->slug : '',
            'sis' => SisNav::share($user, $school, $school && ResolveUrlSchool::isStaffUrl($request) ? '/s/'.$school->slug : ''),
            'support' => $user?->is_super_admin && $school && (int) \App\Services\SupportMode::active($request) === $school->id
                ? ['school' => $school->name]
                : null,
            'ai' => $school ? array_merge(\App\Services\Ai::aiSettings($school), ['usable' => \App\Services\Ai::usingLlm()]) : null,
        ];
    }
}
