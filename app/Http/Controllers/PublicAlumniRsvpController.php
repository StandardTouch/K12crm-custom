<?php

namespace App\Http\Controllers;

use App\Models\AlumniEventInvite;
use App\Services\AlumniEvents;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The RSVP page at /s/{school}/alumni/rsvp/{token}. No login: the link is the key. */
class PublicAlumniRsvpController extends Controller
{
    public function show(string $school, string $token)
    {
        $invite = self::find($token);
        if (!$invite->opened_at) {
            $invite->update(['opened_at' => now()]);
        }

        return Inertia::render('Public/AlumniRsvp', [
            'slug' => $school,
            'token' => $token,
            'schoolName' => Tenant::school()->name,
            'name' => $invite->alumnus?->name,
            'event' => [
                'title' => $invite->event->title,
                'starts_at' => $invite->event->starts_at->format('d M Y, H:i'),
                'venue' => $invite->event->venue,
                'description' => $invite->event->description,
            ],
            'open' => AlumniEvents::open($invite->event),
            'rsvpBy' => $invite->event->rsvp_by?->format('d M Y'),
            'answer' => $invite->registered_at ? 'yes' : ($invite->declined_at ? 'no' : null),
            'guests' => $invite->guests,
            'themeColors' => SettingsController::THEMES[Tenant::school()->theme] ?? [],
        ]);
    }

    public function submit(Request $request, string $school, string $token)
    {
        $invite = self::find($token);
        abort_unless(AlumniEvents::open($invite->event), 422);
        $data = $request->validate([
            'answer' => 'required|in:yes,no',
            'guests' => 'nullable|integer|between:0,5',
        ]);

        if ($data['answer'] === 'yes') {
            $invite->update([
                'registered_at' => $invite->registered_at ?? now(), 'declined_at' => null,
                'guests' => $data['guests'] ?? 0,
            ]);
            $message = __('ui.public.thank_you_we_look_forward');
        } else {
            $invite->update(['declined_at' => now(), 'registered_at' => null, 'guests' => 0]);
            $message = __('ui.public.thank_you_for_letting_us');
        }

        return redirect("/s/{$school}/alumni/rsvp/{$token}")->with('success', $message);
    }

    private static function find(string $token): AlumniEventInvite
    {
        return AlumniEventInvite::with(['alumnus:id,name', 'event'])->where('token', $token)->firstOrFail();
    }
}
