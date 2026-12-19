<?php

namespace App\Http\Controllers;

use App\Services\References;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The referee's page at /s/{school}/references/{token}. No login: the link is the key, and it expires. */
class PublicReferenceController extends Controller
{
    public function show(string $school, string $token)
    {
        $request = References::find($token) ?? abort(404);

        return Inertia::render('Public/Reference', [
            'slug' => $school,
            'token' => $token,
            'schoolName' => Tenant::school()->name,
            'refereeName' => $request->referee_name,
            'studentName' => $request->application->student->fullName(),
            'questions' => $request->questions,
            'expires' => $request->expires_at->format('d M Y'),
            'themeColors' => SettingsController::THEMES[Tenant::school()->theme] ?? [],
        ]);
    }

    public function submit(Request $request, string $school, string $token)
    {
        $ref = References::find($token) ?? abort(404);
        $data = $request->validate([
            'answers' => 'required|array',
            'answers.*' => 'nullable|string|max:2000',
            'letter' => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png',
        ]);

        References::submit($ref, $data['answers'], $request->file('letter'));

        return redirect("/s/{$school}/references/{$token}")->with('success', 'Thank you. Your reference has been received.');
    }
}
