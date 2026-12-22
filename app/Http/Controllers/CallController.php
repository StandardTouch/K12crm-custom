<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Call;
use App\Models\Family;
use App\Models\Inquiry;
use App\Services\Activities;
use App\Services\Dialer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class CallController extends Controller
{
    private const SUBJECTS = [
        'inquiry' => Inquiry::class,
        'application' => Application::class,
        'family' => Family::class,
    ];

    public function dial(Request $request)
    {
        $this->must('calls.dial');
        $data = $request->validate([
            'subject_type' => 'required|in:inquiry,application,family',
            'subject_id' => 'required|integer',
            'number' => 'nullable|string|max:30',
        ]);

        $subject = self::SUBJECTS[$data['subject_type']]::findOrFail($data['subject_id']);
        $number = ($data['number'] ?? null) ?: $this->phoneFor($subject);
        abort_unless($number, 422, __('ui.calls.there_is_no_phone_number'));

        $call = Dialer::dial($request->user(), $number, $subject);

        return back()->with('success', __('ui.calls.calling_the_phone_rings_first', ['number' => $call->from_number]));
    }

    /** Streams a recording through the app, so the provider's link is never shown. Each play is logged. */
    public function recording(Request $request, Call $call)
    {
        $this->must('calls.listen');
        abort_unless($call->recording_path && str_starts_with($call->recording_path, 'https://'), 404);

        $response = Http::timeout(30)->get($call->recording_path);
        abort_unless($response->successful(), 502, __('ui.calls.the_recording_is_not_available'));

        Activities::log($call, 'recording', 'Recording played by '.$request->user()->name, $request->user()->id);

        return response($response->body(), 200, [
            'Content-Type' => $response->header('Content-Type') ?: 'audio/mpeg',
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'inline',
        ]);
    }

    private function phoneFor($subject): ?string
    {
        return match (true) {
            $subject instanceof Inquiry => $subject->phone,
            $subject instanceof Application => $subject->family?->primary_phone,
            $subject instanceof Family => $subject->primary_phone,
            default => null,
        };
    }
}
