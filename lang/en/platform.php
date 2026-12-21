<?php

return [
    'entered' => 'You are now working inside :school in support mode.',
    'tempPassword' => 'Temporary password for :email (shown once, not emailed): :password',
    'exited' => 'You left support mode.',
    'orphansDeleted' => 'Deleted :count user(s) with no school.',
    'deleted' => 'Deleted :name and all of its data.',
    'deleteNotAllowed' => 'Only demo schools and schools named "Test ..." can be deleted here.',
    'deleteNameMismatch' => 'The name does not match. Nothing was deleted.',
    'keepOne' => "A school needs at least one of CRM or SIS on.",
    'crmOnDone' => ":school: CRM is on.",
    'crmOffDone' => ":school: CRM is off. Its data is kept.",
    'planSet' => "Plan for :school is now :plan.",
    'noPlan' => 'no plan',
    'action' => [
        'support.enter' => 'Entered a school (support mode)',
        'support.exit' => 'Left support mode',
        'school.create' => 'Created a school',
        'user.delete' => 'Deleted user accounts',
        'school.delete' => 'Deleted a test or demo school',
        'crm.on' => "Turned CRM on",
        'crm.off' => "Turned CRM off",
        'plan.set' => "Changed a school's plan",
        'sis.on' => 'Turned SIS on',
        'sis.off' => 'Turned SIS off',
        'sis.demo_load' => 'Loaded SIS demo data',
    ],
];
