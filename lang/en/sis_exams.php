<?php

return [
    'line' => 'Line :n',
    'saved' => 'Saved.',
    'paper_saved' => 'Paper saved.',
    'candidates_added' => ':count candidate(s) added.',
    'candidate_removed' => 'Candidate removed.',
    'seated' => ':count candidate(s) seated.',
    'invigilator_saved' => 'Invigilator added.',
    'invigilator_removed' => 'Invigilator removed.',
    'results_imported' => ':count result(s) imported, :errors row(s) with errors.',
    'results_approved' => ':count result(s) approved.',
    'no_room' => 'No room',
    'errors' => [
        'dates_order' => 'The end date must be on or after the start date.',
        'outside_session' => 'The paper date must fall inside the session.',
        'unknown_room' => 'One of the rooms is not in this school.',
        'not_enough_seats' => 'The rooms do not have seats for :count candidate(s). Add rooms or capacity.',
        'unknown_paper' => 'No paper in this session matches that code or name.',
        'unknown_candidate' => 'No candidate with that number for this paper.',
        'bad_mark' => 'The mark must be a number.',
    ],
];
