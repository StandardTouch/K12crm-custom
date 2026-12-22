<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\Grade;
use App\Services\EventCapture;
use App\Support\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use App\Rules\SchoolExists;

/**
 * Public kiosk page at /s/{school}/event/{code}. The tablet saves leads on the device first and sends
 * them here; each send carries the device's own id so a resend is never a second lead.
 */
class EventKioskController extends Controller
{
    public function show(string $school, string $code)
    {
        $event = EventCapture::openEvent($code) ?? abort(404);

        return Inertia::render('Public/EventKiosk', [
            'slug' => $school,
            'schoolName' => Tenant::school()->name,
            'eventName' => $event->name,
            'eventDate' => $event->event_date?->toDateString(),
            'code' => $code,
            'themeColors' => SettingsController::THEMES[Tenant::school()->theme] ?? [],
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    /**
     * Home-screen install for the tablet: opens the kiosk full screen, with the school's name and the event.
     * The kiosk itself is the start page, so the tablet goes straight to capture.
     */
    public function manifest(string $school, string $code): JsonResponse
    {
        $event = EventCapture::openEvent($code) ?? abort(404);
        $start = '/s/'.$school.'/event/'.$code;

        return response()->json([
            'name' => Tenant::school()->name.' · '.$event->name,
            'short_name' => Str::limit($event->name, 12, ''),
            'start_url' => $start,
            'scope' => '/s/'.$school.'/event/'.$code,
            'display' => 'fullscreen',
            'orientation' => 'any',
            'background_color' => '#ffffff',
            'theme_color' => '#8E3A9D',
            'icons' => [],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    public function store(Request $request, string $school, string $code): JsonResponse
    {
        $event = EventCapture::openEvent($code) ?? abort(404);
        $data = $request->validate([
            'client_ref' => 'required|string|max:64',
            'parent_name' => 'required|string|max:120',
            'child_name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email',
            'campus_id' => ['nullable', 'integer', new SchoolExists('campuses')],
            'grade_id' => ['nullable', 'integer', new SchoolExists('grades')],
            'language' => 'nullable|in:en,ar',
            'message' => 'nullable|string|max:900',
            'consent' => 'accepted',
        ]);

        $result = EventCapture::capture($event, $data, $data['client_ref']);

        return response()->json(['ref_no' => $result['inquiry']->ref_no, 'duplicate' => $result['duplicate']]);
    }

    /** Staff leave kiosk mode with the event PIN. */
    public function leave(Request $request, string $school, string $code): JsonResponse
    {
        $event = EventCapture::openEvent($code) ?? abort(404);
        $pin = (string) $request->input('pin', '');

        if (!EventCapture::checkPin($event, $pin)) {
            return response()->json(['ok' => false], 422);
        }

        return response()->json(['ok' => true]);
    }
}
