<?php

namespace App\Http\Controllers;

use App\Models\AlumniEvent;
use App\Models\AlumniEventInvite;
use App\Models\Tag;
use App\Services\AlumniEvents;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Alumni events: create, invite by audience, and check people in on the day. */
class AlumniEventController extends Controller
{
    public function index()
    {
        $this->must('alumni.view');

        return Inertia::render('Alumni/Events', [
            'events' => AlumniEvent::latest('starts_at')->limit(100)->get()->map(fn (AlumniEvent $e) => self::row($e)),
            'tags' => Tag::orderBy('name')->get(['id', 'name']),
            'canManage' => (bool) auth('web')->user()?->can('alumni.events'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('alumni.events');
        $data = $request->validate([
            'title' => 'required|string|max:160', 'starts_at' => 'required|date', 'venue' => 'nullable|string|max:200',
            'description' => 'nullable|string|max:2000', 'rsvp_by' => 'nullable|date|before_or_equal:starts_at',
            'leaving_from' => 'nullable|integer|between:1990,2100', 'leaving_to' => 'nullable|integer|between:1990,2100|gte:leaving_from',
            'tag_id' => ['nullable', Rule::exists('tags', 'id')->where('school_id', Tenant::id())],
        ]);
        $event = AlumniEvent::create($data);

        return redirect('/alumni/events/'.$event->id)->with('success', __('ui.alumni.event_created'));
    }

    public function show(AlumniEvent $event)
    {
        $this->must('alumni.view');

        return Inertia::render('Alumni/Event', [
            'event' => self::row($event),
            'audience' => AlumniEvents::audience($event)->count(),
            'invites' => AlumniEventInvite::with('alumnus:id,name,leaving_year')
                ->where('alumni_event_id', $event->id)->orderBy('id')->get()
                ->map(fn (AlumniEventInvite $i) => [
                    'id' => $i->id, 'name' => $i->alumnus?->name, 'left' => $i->alumnus?->leaving_year,
                    'status' => $i->status(), 'guests' => $i->guests, 'checkedIn' => (bool) $i->attended_at,
                    'canCheckIn' => (bool) $i->registered_at || (bool) $i->invited_at,
                ]),
            'canManage' => (bool) auth('web')->user()?->can('alumni.events'),
        ]);
    }

    public function invite(AlumniEvent $event)
    {
        $this->must('alumni.events');
        $sent = AlumniEvents::invite($event, auth('web')->id());

        return $this->ok($sent.' invitation'.($sent === 1 ? '' : 's').' sent.');
    }

    public function checkIn(AlumniEvent $event, AlumniEventInvite $invite)
    {
        $this->must('alumni.events');
        abort_unless($invite->alumni_event_id === $event->id, 404);
        $invite->update(['attended_at' => $invite->attended_at ?? now()]);

        return $this->ok(__('ui.alumni.checked_in'));
    }

    public static function row(AlumniEvent $e): array
    {
        return [
            'id' => $e->id, 'title' => $e->title, 'starts_at' => $e->starts_at->format('d M Y H:i'),
            'venue' => $e->venue, 'description' => $e->description,
            'rsvp_by' => $e->rsvp_by?->format('d M Y'), 'rsvp_open' => AlumniEvents::open($e),
            'leaving_from' => $e->leaving_from, 'leaving_to' => $e->leaving_to, 'tag_id' => $e->tag_id,
            'invites_sent' => (bool) $e->invites_sent_at,
            'counts' => AlumniEvents::counts($e),
        ];
    }
}
