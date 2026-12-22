<?php

// Phase 5 (SIS). Each lane adds its nav entries here, one line each.
// Entry: [route name, label key (sis_nav.*), permission, group]. An entry shows only when its route exists
// and the user holds its permission. Index routes must use these exact names.
return [
    'nav' => [
        ['sis.home', 'home', 'sis.access', 'daily'],
        ['sis.students.index', 'students', 'sis_students.view', 'students'],
        ['sis.handoff.index', 'handoff', 'sis_handoff.view', 'students'],
        ['sis.placement.index', 'placement', 'sis_students.edit', 'students'],
        ['sis.attendance.index', 'attendance', 'sis_attendance.view', 'daily'],
        ['sis.timetable.index', 'timetable', 'sis_timetable.view', 'daily'],
        ['sis.gradebook.index', 'gradebook', 'sis_grades.view', 'daily'],
        ['sis.reports.index', 'reports', 'sis_reports.view', 'reports'],
        ['sis.notices.index', 'notices', 'sis_notices.view', 'daily'],
        ['sis.family_workflows.index', 'family_workflows', 'sis_families.conferences', 'daily'],
        ['sis.safety.index', 'safety', 'sis_safety.view', 'care'],
        ['sis.wellbeing.index', 'wellbeing', 'sis_behaviour.view|sis_support.view|sis_safeguarding.view|sis_clinic.view', 'care'],
        ['sis.exams.index', 'exams', 'sis_exams.view', 'daily'],
        ['sis.rollover.index', 'rollover', 'sis_rollover.view', 'setup'],
        ['sis.registrar.index', 'registrar', 'sis_registrar.view', 'students'],
        ['sis.import.index', 'import', 'sis_import.run', 'students'],
        ['sis.leadership.index', 'leadership', 'sis_leadership.view', 'reports'],
        ['sis.bookings.index', 'bookings', 'sis_bookings.view', 'daily'],
        ['sis.sync.index', 'sync', 'sis_integrations.view', 'setup'],
        ['sis.setup.index', 'setup', 'sis_setup.view', 'setup'],
    ],
];
