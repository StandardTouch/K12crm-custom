<?php

return [
    'type' => [
        'students' => 'Students',
        'guardians' => 'Guardians',
        'links' => 'Family links',
        'sections' => 'Classes and sections',
        'enrollments' => 'Enrolments',
    ],
    'what_student' => 'Student',
    'what_year' => 'Academic year',
    'what_campus' => 'Campus',
    'what_grade' => 'Grade',
    'what_section' => 'Section',
    'error_type' => 'That import type is not known.',
    'error_unreadable' => 'This file could not be read. Use a CSV or XLSX file with the column names in the first row.',
    'error_required' => ':field is required.',
    'error_required_unmapped' => 'Map a column for these required fields first: :fields.',
    'error_date' => ':field is not a real date: :value. Check the date format.',
    'error_no_guardian' => 'No guardian with that phone or email is in this student\'s family. Import the guardian first.',
    'error_not_found' => ':what not found: :value. Check the spelling against the school setup.',
    'error_choice' => 'Only a duplicate row can take a choice.',
    'error_preview_first' => 'Preview the file before you import it.',
    'flash_done' => 'Import finished. Download the results to see each row.',
    'flash_failed' => 'Import finished with some failed rows. Fix them and run again, or re-upload a corrected file.',
];
