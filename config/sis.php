<?php

// Phase 5 (SIS). Each lane adds its nav entries here, one line each.
// Entry: [route name, label key (sis_nav.*), permission]. An entry shows only when its route exists
// and the user holds its permission. Index routes must use these exact names.
return [
    'nav' => [
        ['sis.home', 'home', 'sis.access'],
        ['sis.students.index', 'students', 'sis_students.view'],
        ['sis.handoff.index', 'handoff', 'sis_handoff.view'],
        ['sis.attendance.index', 'attendance', 'sis_attendance.view'],
        ['sis.timetable.index', 'timetable', 'sis_timetable.view'],
        ['sis.gradebook.index', 'gradebook', 'sis_grades.view'],
        ['sis.reports.index', 'reports', 'sis_reports.view'],
        ['sis.notices.index', 'notices', 'sis_notices.view'],
        ['sis.family_workflows.index', 'family_workflows', 'sis_families.conferences'],
        ['sis.safety.index', 'safety', 'sis_safety.view'],
        ['sis.wellbeing.index', 'wellbeing', 'sis_behaviour.view|sis_support.view|sis_safeguarding.view|sis_clinic.view'],
        ['sis.exams.index', 'exams', 'sis_exams.view'],
        ['sis.rollover.index', 'rollover', 'sis_rollover.view'],
        ['sis.registrar.index', 'registrar', 'sis_registrar.view'],
        ['sis.import.index', 'import', 'sis_import.run'],
        ['sis.leadership.index', 'leadership', 'sis_leadership.view'],
        ['sis.bookings.index', 'bookings', 'sis_bookings.view'],
        ['sis.sync.index', 'sync', 'sis_integrations.view'],
        ['sis.setup.index', 'setup', 'sis_setup.view'],
    ],
];
