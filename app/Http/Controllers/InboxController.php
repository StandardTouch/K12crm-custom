<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Message;
use App\Models\Ticket;
use App\Services\Activities;
use App\Services\AiWhatsAppApprovals;
use App\Services\AiWhatsAppReplies;
use App\Services\Conversations;
use App\Services\Inquiries;
use App\Services\Messaging;
use App\Services\Tickets;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InboxController extends Controller
{
    public function index(Request $request)
    {
        $this->must('inbox.view');
        $channel = $request->string('channel', 'whatsapp')->toString();
        $filter = in_array($request->query('filter'), ['all', 'failed', 'mine', 'unlinked'], true) ? $request->query('filter') : 'all';
        $conversation = $request->query('conversation');

        $thread = null;
        if (is_string($conversation) && $conversation !== '') {
            $messages = Conversations::thread($channel, $conversation);
            $tickets = Ticket::whereIn('source_message_id', $messages->pluck('id'))->pluck('id', 'source_message_id');
            $first = $messages->first();
            $record = $first->subject_type ? $first->regarding : null;
            $thread = [
                'key' => $conversation,
                'label' => Conversations::label($first->subject_type, $record, $first->subject_id, $first->to_address),
                'url' => Conversations::url($record),
                'linked' => (bool) $first->subject_type,
                'to' => $messages->whereNotNull('to_address')->last()?->to_address,
                'messages' => $messages->map(fn ($m) => [
                    'id' => $m->id, 'direction' => $m->direction, 'body' => $m->body, 'subject' => $m->subject,
                    'at' => $m->created_at->format('d M H:i'), 'status' => $m->status, 'statusKey' => Message::statusKey($m->status),
                    'errorKey' => Message::errorKey($m->error), 'aiGenerated' => (bool) $m->ai_generated, 'ticketId' => $tickets[$m->id] ?? null,
                ])->values(),
            ];
        }

        return Inertia::render('Inbox/Index', [
            'channel' => $channel,
            'filter' => $filter,
            'conversations' => Conversations::list($channel, $filter, $request->user()),
            'thread' => $thread,
            'canTicket' => (bool) $request->user()?->can('tickets.create'),
            'aiReplies' => [
                'enabled' => AiWhatsAppReplies::enabled(),
                'canToggle' => (bool) $request->user()?->can('settings.edit'),
                'newContacts' => AiWhatsAppApprovals::newContactsAllowed(),
                'approvals' => collect(AiWhatsAppApprovals::rules())->map(fn ($r) => [
                    'id' => $r['id'], 'label' => self::approvalLabel($r), 'approved_at' => $r['approved_at'],
                ])->values(),
            ],
            'counts' => ['whatsapp' => Message::where('channel', 'whatsapp')->count(), 'email' => Message::where('channel', 'email')->count(), 'sms' => Message::where('channel', 'sms')->count(), 'failed' => Message::where('channel', $channel)->whereIn('status', Message::FAILED_STATUSES)->count()],
            'calls' => Call::latest()->limit(30)->get()->map(fn ($c) => [
                'id' => $c->id, 'from' => $c->from_number, 'outcome' => $c->outcome, 'language' => $c->language,
                'department' => $c->department, 'at' => $c->created_at->format('d M H:i'),
                'direction' => $c->direction, 'recording' => (bool) $c->recording_path && str_starts_with((string) $c->recording_path, 'https://') && (bool) $request->user()?->can('calls.listen'),
            ]),
            'canSend' => (bool) $request->user()?->can('inbox.create'),
        ]);
    }

    public function send(Request $request)
    {
        $this->must('inbox.create');
        $data = $request->validate([
            'channel' => 'required|in:whatsapp,sms,email', 'body' => 'required|string|max:1000',
            'conversation' => 'nullable|string|max:200', 'to' => 'required_without:conversation|nullable|string|max:120',
        ]);

        if (! empty($data['conversation'])) {
            ['subject' => $subject, 'to' => $to] = Conversations::resolve($data['channel'], $data['conversation']);
            abort_unless($to, 422);
        } else {
            $to = $data['to'];
            $subject = Conversations::matchContact($data['channel'], $to);
        }
        $message = Messaging::send($data['channel'], $subject, $to, __('messaging.inbox.subject'), $data['body'], null, auth('web')->id());

        return match ($message?->status) {
            'Not configured' => back()->with('error', __('messaging.flash.not_configured')),
            'Failed' => back()->with('error', __('messaging.flash.failed')),
            default => $this->ok(__('messaging.flash.sent')),
        };
    }

    /** Demo schools only: advances Sent > Delivered > Read by hand. Live schools get status from provider webhooks. */
    public function tick(Message $message)
    {
        $this->must('inbox.create');
        abort_unless(\App\Support\Tenant::school()?->isDemo(), 404);
        $next = ['Sent' => 'Delivered', 'Delivered' => 'Read'][$message->status] ?? null;
        if ($next) {
            $message->update(['status' => $next]);
        }

        return $this->ok(__('ui.inbox.status', ['status' => $message->fresh()->status]));
    }

    /** Admins switch after-hours AI replies on or off. Off by default. */
    private static function approvalLabel(array $r): string
    {
        return match ($r['scope']) {
            'all' => 'Every conversation',
            'after' => 'Leads since '.$r['after'],
            'source' => 'Sources: '.implode(', ', $r['sources']),
            'lead' => 'Single leads: '.implode(', ', $r['lead_ids']),
            default => $r['scope'],
        };
    }

    /** Asks for an approval scope for AI WhatsApp replies, or revokes one. Needs settings.edit. */
    public function approveAi(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate([
            'scope' => 'required|in:'.implode(',', AiWhatsAppApprovals::SCOPES),
            'after' => 'required_if:scope,after|nullable|date',
            'sources' => 'required_if:scope,source|array|max:20',
            'sources.*' => 'string|max:40',
            'lead_ids' => 'required_if:scope,lead|array|max:200',
            'lead_ids.*' => 'integer',
            'new_contacts' => 'nullable|boolean',
        ]);
        if (array_key_exists('new_contacts', $data) && $data['new_contacts'] !== null) {
            AiWhatsAppApprovals::setNewContacts((bool) $data['new_contacts']);
        }
        AiWhatsAppApprovals::approve($data, $request->user()?->id);

        return $this->ok(__('ui.inbox.approval_saved'));
    }

    public function revokeAi(Request $request, string $approval)
    {
        $this->must('settings.edit');
        AiWhatsAppApprovals::revoke($approval);

        return $this->ok(__('ui.inbox.approval_removed'));
    }

    public function aiReplies(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate(['enabled' => 'required|boolean']);
        AiWhatsAppApprovals::write(['enabled' => $data['enabled']]);

        return $this->ok($data['enabled'] ? 'After-hours AI replies are on.' : 'After-hours AI replies are off.');
    }

    /** Turns an inbound message into a support ticket and opens it. */
    public function makeTicket(Message $message)
    {
        $this->must('tickets.create');
        abort_unless($message->direction === 'in', 422);
        $ticket = Tickets::fromMessage($message, auth('web')->id());

        return redirect('/support/'.$ticket->id)->with('success', __('ui.inbox.ticket_opened_from_this_message', ['ref' => $ticket->ref_no]));
    }

    /** Dev panel: simulate an incoming WhatsApp message. Creates or matches an inquiry. */
    public function simulateWhatsapp(Request $request)
    {
        $this->must('inbox.create');
        $data = $request->validate(['from' => 'required|string', 'body' => 'required|string', 'parent_name' => 'nullable|string', 'child_name' => 'nullable|string']);

        $existing = \App\Models\Inquiry::where('phone', $data['from'])->first();
        $message = Messaging::receive('whatsapp', $existing, $data['from'], $data['body']);

        if (!$existing) {
            $result = Inquiries::create([
                'parent_name' => $data['parent_name'] ?: 'WhatsApp contact',
                'child_name' => $data['child_name'] ?: \App\Models\Inquiry::UNKNOWN_CHILD,
                'phone' => $data['from'],
                'message' => $data['body'],
                'language' => preg_match('/\p{Arabic}/u', $data['body']) ? 'ar' : 'en',
            ], 'whatsapp');
            $message->update(['subject_type' => $result['inquiry']->getMorphClass(), 'subject_id' => $result['inquiry']->id]);
        } else {
            Activities::log($existing, 'whatsapp', 'Parent: '.$data['body']);
        }

        return $this->ok(__('ui.inbox.incoming_whatsapp_message_handled'));
    }

    /** Dev panel: a missed call from an unknown number becomes an inquiry with a callback task. */
    public function simulateCall(Request $request)
    {
        $this->must('inbox.create');
        $data = $request->validate(['from' => 'required|string', 'language' => 'required|in:en,ar', 'department' => 'required|string', 'answered' => 'required|boolean']);

        $match = \App\Models\Inquiry::where('phone', $data['from'])->first();
        $outcome = $data['answered'] ? 'Answered' : 'Missed';
        $call = Call::create([
            'from_number' => $data['from'], 'outcome' => $outcome, 'language' => $data['language'],
            'department' => $data['department'], 'subject_type' => $match?->getMorphClass(), 'subject_id' => $match?->id,
        ]);

        if (!$data['answered']) {
            $inquiry = $match ?? Inquiries::create([
                'parent_name' => 'Caller '.substr($data['from'], -4), 'child_name' => \App\Models\Inquiry::UNKNOWN_CHILD,
                'phone' => $data['from'], 'language' => $data['language'], 'message' => 'Missed call to '.$data['department'],
            ], 'call')['inquiry'];
            $inquiry->tasks()->create([
                'school_id' => $inquiry->school_id, 'title' => 'Call back: missed call', 'due_at' => now()->addHours(2),
                'assignee_id' => $inquiry->assignee_id,
            ]);
            $call->update(['subject_type' => $inquiry->getMorphClass(), 'subject_id' => $inquiry->id]);
        }

        return $this->ok($outcome.' call logged.');
    }

    /** Dev panel: a Meta or Google lead drops in with UTM tags. */
    public function simulateLead(Request $request)
    {
        $this->must('inbox.create');
        $data = $request->validate(['source' => 'required|in:meta,google', 'campaign' => 'required|string|max:80']);
        $n = random_int(1000, 9999);
        Inquiries::create([
            'parent_name' => 'Lead '.$n, 'child_name' => 'Child '.$n, 'phone' => '05'.random_int(10000000, 99999999),
            'utm_campaign' => $data['campaign'], 'message' => 'Lead form', 'language' => 'en',
        ], $data['source']);

        return $this->ok(__('ui.inbox.lead_created_from', ['source' => ucfirst($data['source'])]));
    }
}
