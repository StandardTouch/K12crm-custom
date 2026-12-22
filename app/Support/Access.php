<?php

namespace App\Support;

/**
 * Roles and permissions, seeded per school (spatie team = school_id).
 * Permission names follow module.action.
 */
class Access
{
    public const ACTIONS = ['view', 'create', 'edit', 'delete', 'export', 'approve', 'assign'];

    public const ROLES = [
        'School administrator' => ['*'],
        'Principal' => ['*.view', 'sis.access', 'applications.approve', 'offers.approve', 'exceptions.approve', 'reports.export', 'sis_reports.approve', 'sis_exams.approve', 'sis_audit.view', 'discounts.approve', 'sis_grades.unlock'],
        'Admissions manager' => ['inquiries.*', 'applications.*', 'tickets.*', 'reenrolment.*', 'alumni.*', 'reviews.*', 'documents.*', 'seats.*', 'calendar.*', 'offers.*', 'invoices.view', 'reports.view', 'reports.export', 'reports.schedule', 'reports.admissions.view', 'reports.staff.view', 'forms.view', 'forms.edit', 'automation.*', 'inbox.*', 'ai.*', 'tags.*', 'forecast.view', 'settings.view', 'settings.admissions.manage', 'calls.*'],
        'Admissions officer' => ['inquiries.view', 'inquiries.create', 'inquiries.edit', 'inquiries.assign', 'applications.view', 'applications.create', 'applications.edit', 'documents.view', 'documents.edit', 'calendar.view', 'calendar.create', 'calendar.sync', 'inbox.view', 'inbox.create', 'ai.use', 'ai.coach', 'ai.assist', 'tags.apply', 'forecast.view', 'calls.dial', 'calls.view'],
        'Marketing manager' => ['inquiries.view', 'reports.view', 'reports.export', 'reports.admissions.view', 'marketing.*', 'inbox.view'],
        'Finance officer' => ['invoices.*', 'payments.*', 'applications.view', 'reports.view', 'reports.export', 'reports.finance.view', 'inbox.view', 'inbox.create'],
        'Academic reviewer' => ['applications.view', 'reviews.*', 'documents.view', 'calendar.view', 'calendar.sync'],
        'Parent' => [],
        'Support agent' => ['inbox.view', 'inbox.create', 'inquiries.view', 'tickets.*'],
        'Group administrator' => ['*.view', 'sis.access', 'reports.export', 'group.view'],
        'Forms designer' => ['forms.view', 'forms.edit', 'forms.publish', 'settings.view'],
        ...SisAccess::ROLES,
    ];

    /** Every concrete permission name used in the app. */
    public static function allPermissions(): array
    {
        $names = [
            'inquiries' => ['view', 'create', 'edit', 'delete', 'export', 'assign', 'merge'],
            'applications' => ['view', 'create', 'edit', 'delete', 'export', 'approve', 'assign'],
            'documents' => ['view', 'edit', 'view_confidential'],
            'seats' => ['view', 'edit', 'approve'],
            'calendar' => ['view', 'create', 'edit', 'sync'],
            'reviews' => ['view', 'create', 'edit'],
            'offers' => ['view', 'create', 'approve', 'send'],
            'invoices' => ['view', 'create', 'edit'],
            'payments' => ['view', 'create', 'refund'],
            'discounts' => ['approve'],
            'inbox' => ['view', 'create'],
            'automation' => ['view', 'edit'],
            'marketing' => ['view', 'edit', 'send'],
            'reports' => ['view', 'export', 'schedule', 'admissions.view', 'finance.view', 'staff.view'],
            'forms' => ['view', 'edit', 'publish'],
            'settings' => ['view', 'edit', 'admissions.manage'],
            'users' => ['view', 'edit'],
            'exceptions' => ['approve'],
            'ai' => ['use', 'coach', 'assist', 'review', 'playbooks.approve', 'autopilot.enable', 'autopilot.manage'],
            'tags' => ['manage', 'apply'],
            'forecast' => ['view'],
            'students' => ['view', 'view_sensitive'],
            'tickets' => ['view', 'create', 'edit', 'assign'],
            'reenrolment' => ['view', 'edit'],
            'alumni' => ['view', 'edit', 'events'],
            'saved_replies' => ['manage'],
            'group' => ['view'],
            'security' => ['audit'],
            'roles' => ['manage'],
            'calls' => ['view', 'dial', 'listen'],
            'telephony' => ['manage'],
        ];

        $out = [];
        foreach ($names as $module => $actions) {
            foreach ($actions as $a) {
                $out[] = "{$module}.{$a}";
            }
        }

        return array_merge($out, SisAccess::permissions());
    }

    /**
     * Roles that grant a permission, for the no-access message. School administrator is only
     * named when no other role grants it.
     */
    public static function rolesFor(string $permission): array
    {
        $out = [];
        foreach (self::ROLES as $name => $patterns) {
            if ($name === 'School administrator' || $name === 'Parent') {
                continue;
            }
            if (in_array($permission, self::expand($patterns), true)) {
                $out[] = $name;
            }
        }

        return $out ?: ['School administrator'];
    }

    /** Never granted by a *.view wildcard; only by name, by module.* or by *. */
    public const NEED_TO_KNOW = ['group.view', 'sis_safeguarding.view', 'sis_clinic.view', 'sis_support.view'];

    /** Expands wildcard grants like inquiries.* and *.view. */
    public static function expand(array $patterns): array
    {
        $all = self::allPermissions();
        $out = [];
        foreach ($patterns as $p) {
            if ($p === '*') {
                $out = array_merge($out, $all);
            } elseif (str_starts_with($p, '*.')) {
                $suffix = substr($p, 2);
                $out = array_merge($out, array_filter($all, fn ($n) => str_ends_with($n, '.'.$suffix) && ! in_array($n, self::NEED_TO_KNOW, true)));
            } elseif (str_ends_with($p, '.*')) {
                $prefix = substr($p, 0, -2);
                $out = array_merge($out, array_filter($all, fn ($n) => str_starts_with($n, $prefix.'.')));
            } else {
                $out[] = $p;
            }
        }

        return array_values(array_unique($out));
    }
}
