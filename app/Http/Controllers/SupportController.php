<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketSurvey;
use App\Models\User;
use App\Services\Activities;
use App\Services\StatusChanges;
use App\Services\Tickets;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Staff support desk: list, detail, reply, assign, resolve. */
class SupportController extends Controller
{
    public function index(Request $request)
    {
        $this->must('tickets.view');
        $status = $request->query('status', 'open');

        $query = Ticket::with('family:id,name')->latest('id');
        $query = match ($status) {
            'all' => $query,
            'breached' => $query->where('sla_breached', true)->whereNull('resolved_at'),
            'resolved' => $query->whereIn('status', ['Resolved', 'Closed']),
            default => $query->whereIn('status', ['Open', 'Waiting on parent']),
        };

        return Inertia::render('Support/Index', [
            'status' => $status,
            'tickets' => $query->limit(200)->get()->map(fn (Ticket $t) => self::row($t)),
            'counts' => [
                'open' => Ticket::whereIn('status', ['Open', 'Waiting on parent'])->count(),
                'breached' => Ticket::where('sla_breached', true)->whereNull('resolved_at')->count(),
            ],
            'canEdit' => (bool) auth('web')->user()?->can('tickets.edit'),
        ]);
    }

    public function show(Ticket $ticket)
    {
        $this->must('tickets.view');

        return Inertia::render('Support/Show', [
            'ticket' => self::row($ticket->load('family:id,name', 'assignee:id,name', 'survey')),
            'messages' => $ticket->messages()->get()->map(fn ($m) => [
                'id' => $m->id, 'author' => $m->author_type, 'body' => $m->body, 'at' => $m->created_at->format('d M H:i'),
            ]),
            'survey' => $ticket->survey ? ['rating' => $ticket->survey->rating, 'comment' => $ticket->survey->comment] : null,
            'canEdit' => (bool) auth('web')->user()?->can('tickets.edit'),
            'canAssign' => (bool) auth('web')->user()?->can('tickets.assign'),
            'assignees' => $this->assigneeOptions()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'me' => auth('web')->id(),
            'history' => StatusChanges::forDisplay($ticket),
        ]);
    }

    /** Only this school's staff who can work tickets. */
    private function assigneeOptions()
    {
        return User::query()->staffOf(Tenant::id())->orderBy('users.name')->get(['users.id', 'users.name'])
            ->filter(fn (User $u) => $u->can('tickets.edit'))->values();
    }

    public function reply(Request $request, Ticket $ticket)
    {
        $this->must('tickets.edit');
        $data = $request->validate(['body' => 'required|string|max:4000']);
        Tickets::staffReply($ticket, $data['body'], auth('web')->id());

        return $this->ok(__('support.reply_sent'));
    }

    public function assign(Request $request, Ticket $ticket)
    {
        $this->must('tickets.assign');
        $ids = $this->assigneeOptions()->pluck('id')->all();
        $data = $request->validate(['assignee_id' => ['nullable', 'integer', Rule::in($ids)]]);
        $old = (int) $ticket->assignee_id;
        $ticket->update(['assignee_id' => $data['assignee_id'] ?? null]);
        Activities::log($ticket, 'system', 'Assigned to '.(User::find($data['assignee_id'] ?? 0)?->name ?? 'nobody').'.', auth('web')->id());
        if ((int) $ticket->assignee_id !== $old) {
            \App\Services\CrmNotify::ticketAssigned($ticket, auth()->id());
        }

        return $this->ok(__('support.assigned'));
    }

    public function resolve(Ticket $ticket)
    {
        $this->must('tickets.edit');
        Tickets::resolve($ticket);

        return $this->ok(__('support.resolved'));
    }

    public static function row(Ticket $t): array
    {
        $dueIn = $t->sla_due_at && !$t->first_response_at ? $t->sla_due_at->diffForHumans() : null;

        return [
            'id' => $t->id, 'ref' => $t->ref_no, 'subject' => $t->subject, 'category' => $t->category,
            'priority' => $t->priority, 'channel' => $t->channel, 'status' => $t->status,
            'family_id' => $t->family_id, 'family' => $t->family?->name, 'assignee' => $t->assignee?->name, 'assignee_id' => $t->assignee_id,
            'sla_due' => $t->sla_due_at?->format('d M H:i'), 'sla_breached' => (bool) $t->sla_breached,
            'sla_note' => $t->resolved_at ? __('ui.support.resolved') : ($t->first_response_at ? __('ui.support.responded') : $dueIn),
            'created' => $t->created_at->format('d M H:i'),
        ];
    }
}
