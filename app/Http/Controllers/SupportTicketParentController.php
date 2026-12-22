<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\Tickets;
use Illuminate\Http\Request;

/** Parent side of support tickets. Every ticket is checked against the parent's family. */
class SupportTicketParentController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => 'required|string|max:160',
            'body' => 'required|string|max:4000',
            'category' => 'nullable|in:'.implode(',', Ticket::CATEGORIES),
        ]);
        $ticket = Tickets::open($data + ['priority' => 'normal'], 'portal', $request->user('parent')->family_id);

        return back()->with('success', __('ui.parent.ticket_sent', ['ref' => $ticket->ref_no]));
    }

    public function reply(Request $request, Ticket $ticket)
    {
        $this->ownTicket($request, $ticket);
        $data = $request->validate(['body' => 'required|string|max:4000']);
        Tickets::parentReply($ticket, $data['body'], $request->user('parent')->id);

        return back()->with('success', __('support.reply_sent'));
    }

    /** One satisfaction answer per ticket, only after it is resolved. */
    public function survey(Request $request, Ticket $ticket)
    {
        $this->ownTicket($request, $ticket);
        abort_unless($ticket->resolved_at, 422, __('ui.parent.ticket_is_not_resolved_yet'));
        $data = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:500']);
        \App\Models\TicketSurvey::firstOrCreate(['ticket_id' => $ticket->id], $data);

        return back()->with('success', __('ui.parent.thank_you_for_your_answer'));
    }

    private function ownTicket(Request $request, Ticket $ticket): void
    {
        abort_unless($ticket->family_id && $ticket->family_id === $request->user('parent')->family_id, 404);
    }
}
