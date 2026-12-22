<?php

namespace App\Support;

use App\Models\School;
use App\Models\User;
use App\Services\Sis\Sis;

/** Where each role lands after sign-in. Null means the admissions dashboard. */
class RoleHome
{
    public const NONE = 'none';

    public static function path(User $user, ?School $school): ?string
    {
        if (! $school || $user->is_super_admin) {
            return null;
        }
        $crm = (bool) $school->crm_enabled;
        $sis = Sis::enabled($school);

        return match (true) {
            $crm && $user->hasRole('Group administrator') && $user->can('group.view') => '/group',
            $crm && $user->can('inquiries.view') => null,
            $crm && $user->can('invoices.view') => '/home/finance',
            $crm && $user->can('applications.view') => '/applications',
            $crm && $user->can('forms.view') => '/forms',
            $sis && $user->can('sis_registrar.view') => '/sis/registrar',
            $sis && $user->can('sis.access') => '/sis',
            default => self::NONE,
        };
    }
}
