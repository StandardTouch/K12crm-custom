<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\Tickets;
use Illuminate\Http\Request;

/** Parent side of support tickets. Every ticket is checked against the parent's family. */
class SupportTicketParentController extends Controller
{
    public function index(Request $request)
    {
        $family = $request->user('parent')->family_id;

        return response()->json(['tickets' => Ticket::where('family_id', $family)->latest('id')->get()->map(fn (Ticket $t) => [
            'ref' => $t->ref_no, 'subject' => $t->subject, 'status' => $t->status, 'id' => $t->id,
        ])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => 'required|string|max:160',
            'body' => 'required|string|max:4000',
            'category' => 'nullable|in:'.implode(',', Ticket::CATEGORIES),
        ]);
        $ticket = Tickets::open($data + ['priority' => 'normal'], 'portal', $request->user('parent')->family_id);

        return response()->json(['ref' => $ticket->ref_no], 201);
    }

    public function reply(Request $request, Ticket $ticket)
    {
        $this->ownTicket($request, $ticket);
        $data = $request->validate(['body' => 'required|string|max:4000']);
        Tickets::parentReply($ticket, $data['body']);

        return response()->json(['ok' => true]);
    }

    /** One satisfaction answer per ticket, only after it is resolved. */
    public function survey(Request $request, Ticket $ticket)
    {
        $this->ownTicket($request, $ticket);
        abort_unless($ticket->resolved_at, 422, 'Ticket is not resolved yet.');
        $data = $request->validate(['rating' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:500']);
        \App\Models\TicketSurvey::firstOrCreate(['ticket_id' => $ticket->id], $data);

        return response()->json(['ok' => true]);
    }

    private function ownTicket(Request $request, Ticket $ticket): void
    {
        abort_unless($ticket->family_id && $ticket->family_id === $request->user('parent')->family_id, 404);
    }
}
