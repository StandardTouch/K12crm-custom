<?php

namespace App\Http\Controllers;

use App\Models\MarketingCampaign;
use App\Services\EventCapture;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Staff side of exhibition and open-day capture: create events, set the kiosk PIN, close an event. */
class EventController extends Controller
{
    public function index()
    {
        $this->must('marketing.view');

        return Inertia::render('Marketing/Events', [
            'events' => MarketingCampaign::where('type', 'event')->orderByDesc('event_date')->orderByDesc('id')->get()->map(fn ($e) => [
                'id' => $e->id, 'name' => $e->name, 'code' => $e->event_code,
                'date' => $e->event_date?->toDateString(), 'hasPin' => (bool) $e->pin_hash,
                'closed' => (bool) $e->closed_at, 'leads' => EventCapture::leadCount($e),
                'path' => "/s/".\App\Support\Tenant::school()->slug."/event/{$e->event_code}",
            ]),
            'canEdit' => (bool) auth('web')->user()?->can('marketing.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('marketing.edit');
        $data = $request->validate(['name' => 'required|string|max:120', 'event_date' => 'nullable|date', 'pin' => 'required|digits_between:4,8']);

        $event = MarketingCampaign::create([
            'name' => $data['name'], 'type' => 'event', 'channel' => 'email', 'event_code' => EventCapture::code($data['name']),
            'event_date' => $data['event_date'] ?? null,
        ]);
        EventCapture::setPin($event, $data['pin']);

        return $this->ok('Event created. Open the kiosk link on the tablet.');
    }

    public function pin(Request $request, MarketingCampaign $campaign)
    {
        $this->must('marketing.edit');
        abort_unless($campaign->type === 'event', 404);
        $data = $request->validate(['pin' => 'required|digits_between:4,8']);
        EventCapture::setPin($campaign, $data['pin']);

        return $this->ok('Kiosk PIN changed.');
    }

    public function close(MarketingCampaign $campaign)
    {
        $this->must('marketing.edit');
        abort_unless($campaign->type === 'event', 404);
        $campaign->update(['closed_at' => now()]);

        return $this->ok('Event closed. The kiosk link no longer takes leads.');
    }
}
