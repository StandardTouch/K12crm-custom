<?php

return [
    'link_hidden' => '[sign-in link hidden]',
    'flash' => [
        'sent' => 'Message sent.',
        'not_configured' => 'Saved, but not sent: this channel is not set up for the school yet.',
        'failed' => 'The message could not be sent. Check the inbox for details.',
        'offer_sent' => 'Offer sent to the parent.',
        'offer_saved_not_sent' => 'Offer marked as sent, but no email went out: email is not set up for this school.',
        'offer_saved_failed' => 'Offer marked as sent, but the email failed. Check the inbox.',
        'workflow_saved' => 'Workflow saved.',
        'workflow_deleted' => 'Workflow deleted.',
        'broadcast_queued' => 'Broadcast queued. It starts in a moment.',
        'broadcast_scheduled' => 'Broadcast scheduled.',
        'broadcast_cancelled' => 'Broadcast cancelled.',
        'test_sent' => 'Test message sent.',
    ],
    'inbox' => ['subject' => 'Message'],
    'broadcast' => ['test_prefix' => '[Test]'],
    'automation' => [
        'default_task' => 'Follow up',
        'default_body' => 'Thank you for your message, {parent}. Our team will be in touch.',
        'no_steps' => 'Add at least one step.',
    ],
    'notify' => [
        'lead_assigned' => 'New lead assigned to you: :name (:ref)',
        'application_assigned' => 'Application :ref assigned to you',
        'ticket_assigned' => 'Ticket :ref assigned to you: :subject',
        'parent_replied' => ':name replied by :channel',
        'ticket_sla' => 'Ticket :ref is past its response time',
        'inquiry_overdue_first_reply' => 'First reply overdue: :name (:ref)',
        'inquiry_overdue_follow_up' => 'Follow-up overdue: :name (:ref)',
        'inquiry_overdue_escalated' => 'Escalated, overdue with no action: :name (:ref)',
        'workflow' => 'Workflow ":workflow": :text',
    ],
];
