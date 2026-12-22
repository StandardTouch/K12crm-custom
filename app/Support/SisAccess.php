<?php

namespace App\Support;

/**
 * Phase 5 (SIS) permissions and roles. Access reads these and merges them in, so roles seed per school
 * the same way the existing ones do. Add a permission here only with the lane that needs it.
 */
class SisAccess
{
    /** Module => actions. Permission names are module.action, for example sis_students.view. */
    public const MODULES = [
        'sis' => ['access'],
        'sis_setup' => ['view', 'edit'],
        'sis_students' => ['view', 'create', 'edit', 'export', 'view_sensitive', 'lifecycle'],
        'sis_families' => ['view', 'edit', 'conferences'],
        'sis_handoff' => ['view', 'approve'],
        'sis_timetable' => ['view', 'edit', 'publish'],
        'sis_attendance' => ['view', 'take', 'amend', 'amend_own', 'view_all'],
        'sis_notices' => ['view', 'send', 'send_wide'],
        'sis_grades' => ['view', 'enter', 'lock', 'correct', 'correct_all', 'unlock'],
        'sis_reports' => ['view', 'edit', 'approve', 'publish'],
        'sis_rollover' => ['view', 'apply'],
        'sis_safety' => ['view', 'edit'],
        'sis_safeguarding' => ['view', 'edit'],
        'sis_clinic' => ['view', 'edit'],
        'sis_support' => ['view', 'edit'],
        'sis_behaviour' => ['view', 'edit'],
        'sis_exams' => ['view', 'edit', 'approve'],
        'sis_progression' => ['manage'],
        'sis_registrar' => ['view', 'edit', 'export'],
        'sis_import' => ['run'],
        'sis_integrations' => ['view', 'retry', 'manage'],
        'sis_audit' => ['view'],
        'sis_leadership' => ['view'],
        'sis_evidence' => ['view', 'edit'],
        'sis_bookings' => ['view', 'edit'],
        'sis_ai' => ['use'],
    ];

    /** Built-in SIS roles, same pattern as Access::ROLES. Student is for the student portal (no staff permissions). */
    public const ROLES = [
        'Teacher' => ['sis.access', 'sis_students.view', 'sis_timetable.view', 'sis_attendance.view', 'sis_attendance.take',
            'sis_grades.view', 'sis_grades.enter', 'sis_reports.view', 'sis_reports.edit', 'sis_behaviour.view', 'sis_behaviour.edit',
            'sis_safety.view', 'sis_bookings.*', 'sis_ai.use', 'sis_exams.view', 'sis_families.conferences'],
        'Homeroom teacher' => ['sis.access', 'sis_students.view', 'sis_timetable.view', 'sis_attendance.view', 'sis_attendance.take',
            'sis_grades.view', 'sis_grades.enter', 'sis_reports.view', 'sis_reports.edit', 'sis_behaviour.view', 'sis_behaviour.edit',
            'sis_safety.view', 'sis_bookings.*', 'sis_ai.use', 'sis_exams.view', 'sis_families.conferences',
            'sis_attendance.amend_own', 'sis_notices.view', 'sis_notices.send', 'sis_families.view'],
        'Head of department' => ['sis.access', 'sis_exams.edit', 'sis_students.view', 'sis_timetable.view', 'sis_attendance.view', 'sis_attendance.take',
            'sis_grades.view', 'sis_grades.enter', 'sis_reports.view', 'sis_reports.edit', 'sis_behaviour.view', 'sis_behaviour.edit',
            'sis_safety.view', 'sis_bookings.*', 'sis_ai.use', 'sis_exams.view', 'sis_families.conferences', 'sis_progression.manage',
            'sis_grades.lock', 'sis_grades.correct', 'sis_reports.approve', 'sis_leadership.view', 'sis_timetable.edit'],
        'Registrar' => ['sis.access', 'sis_exams.*', 'sis_students.*', 'sis_families.*', 'sis_handoff.*', 'sis_setup.*', 'sis_timetable.*',
            'sis_attendance.view', 'sis_attendance.view_all', 'sis_attendance.amend', 'sis_reports.view', 'sis_reports.publish',
            'sis_rollover.*', 'sis_registrar.*', 'sis_import.run', 'sis_integrations.view', 'sis_integrations.retry', 'sis_notices.*', 'sis_evidence.*',
            'sis_progression.manage'],
        'Nurse' => ['sis.access', 'sis_students.view', 'sis_safety.*', 'sis_clinic.*'],
        'Counsellor' => ['sis.access', 'sis_students.view', 'sis_behaviour.*', 'sis_support.*', 'sis_safety.view'],
        'Safeguarding lead' => ['sis.access', 'sis_students.view', 'sis_students.view_sensitive', 'sis_safeguarding.*',
            'sis_behaviour.*', 'sis_safety.*', 'sis_support.view'],
        'Student' => [],
    ];

    /** Every SIS permission name, in module.action form. */
    public static function permissions(): array
    {
        $out = [];
        foreach (self::MODULES as $module => $actions) {
            foreach ($actions as $action) {
                $out[] = "{$module}.{$action}";
            }
        }

        return $out;
    }
}
