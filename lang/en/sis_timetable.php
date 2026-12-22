<?php

return [
    'widget' => [
        'title' => 'My lessons today',
    ],
    'approved' => 'Timetable approved.',
    'published' => 'Timetable published.',
    'archived' => 'Timetable archived.',
    'cell_saved' => 'Lesson saved.',
    'cell_removed' => 'Lesson removed.',
    'covered' => 'Cover saved.',
    'imported' => ':count lessons saved as a draft.',
    'errors' => [
        'cycle_range' => 'A cycle has 5 days (weekly) or 6 to 10 days (rotating).',
        'not_draft' => 'Only a draft can be approved.',
        'clashes_block_approval' => 'Fix the clashes before you approve.',
        'not_approved' => 'Approve the version before you publish it.',
        'overlap' => 'Another version (:name) is already published from that date.',
        'read_only' => 'This version is published or archived, so it is read only.',
        'archive_published' => 'A published version cannot be archived. Publish a newer one instead.',
        'period_break' => 'Lessons cannot go in a break.',
        'room_not_campus' => 'That room is not on this timetable\'s campus.',
        'unknown_group' => 'That class is not in this campus and year.',
        'teacher_not_staff' => 'That teacher is not a staff user with a teaching role.',
        'slot_has_no_teacher' => 'This lesson has no teacher to cover.',
        'slot_not_on_date' => 'This lesson does not run on that date.',
        'cover_same_teacher' => 'The cover teacher must be someone else.',
    ],
    'clash' => [
        'teacher' => 'The same teacher is in two lessons at the same time on day :day.',
        'room' => 'The same room is used by two lessons on day :day.',
        'class' => 'The same class is in two lessons on day :day.',
        'student' => 'Students in both classes: :count on day :day. Those classes cannot share a period.',
        'capacity' => 'The class has :count students, more than the room holds (:capacity).',
    ],
    'import' => [
        'bad_day' => 'Day must be between 1 and :max.',
        'unknown_period' => 'Period not found in the bell schedule.',
        'unknown_group' => 'Class not found for this campus and year.',
        'unknown_room' => 'Room not found on this campus.',
        'unknown_teacher' => 'No staff user with that email.',
    ],
];
