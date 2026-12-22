<?php

return [
    'convert' => [
        'already_converted' => 'This inquiry already has an application, so we opened it.',
    ],
    'inquiry' => [
        'status_invalid' => 'Choose a status from the list.',
        'convert_first' => 'Start an application from the inquiry page before moving it to :status.',
        'lost_reason_required' => 'Choose a reason from the list.',
        'lost_note_required' => 'Add a short note for the reason Other.',
        'lost_from_inquiry_page' => 'Close a lead as Lost from its inquiry page, where you choose the reason.',
        'column_not_allowed' => 'That column cannot hold an inquiry.',
    ],
    'seats' => [
        'no_capacity' => 'No seat capacity is set for this grade and campus. Set it on the Seats page first.',
        'full' => 'This grade is full.',
        'offer_waitlist' => 'Add the applicant to the waitlist?',
        'reserved' => 'Seat reserved for :days days.',
        'already_reserved' => 'This application already holds a seat until :date.',
        'waitlisted' => 'Added to the waitlist at position :position.',
        'already_waitlisted' => 'Already on the waitlist at position :position.',
    ],
    'offers' => [
        'create_wrong_stage' => 'An offer can be drafted only after admission is approved.',
        'already_open' => 'This application already has an open offer.',
        'not_pending' => 'Only an offer waiting for approval can be approved.',
        'approver_is_drafter' => 'You drafted this offer, so someone else must approve it.',
        'not_ready_to_send' => 'Only an approved offer can be sent.',
        'send_failed' => 'The offer was not sent: :reason',
        'expired' => 'This offer expired on :date. Please contact the school if you still want the place.',
        'not_open' => 'This offer is not open for a response.',
        'reason_expired' => 'Offer expired',
        'expired_stage_kept' => 'Offer expired. The stage was kept because this school does not allow a move to Closed; the seat was released.',
    ],
];
