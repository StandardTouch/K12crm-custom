<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\Grade;
use App\Services\Inquiries;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Public web form at /s/{school}/apply. Creates an inquiry through the same service as staff. */
class PublicInquiryController extends Controller
{
    public function show(string $school)
    {
        return Inertia::render('Public/Inquiry', [
            'slug' => $school,
            'schoolName' => \App\Support\Tenant::school()->name,
            'themeColors' => \App\Http\Controllers\SettingsController::THEMES[\App\Support\Tenant::school()->theme] ?? [],
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, string $school)
    {
        // Honeypot: people never see this field. A filled one is a bot, so answer as usual and keep nothing.
        if (filled($request->input('website'))) {
            return redirect("/s/{$school}/apply")->with('success', __('public.thanks'));
        }

        $data = $request->validate([
            'parent_name' => 'required|string|max:120',
            'child_name' => 'required|string|max:120',
            'child_dob' => 'nullable|date|before:today',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email',
            'campus_id' => 'nullable|exists:campuses,id',
            'grade_id' => 'nullable|exists:grades,id',
            'language' => 'nullable|in:en,ar',
            'message' => 'nullable|string|max:900',
            'consent' => 'accepted',
        ]);

        $result = Inquiries::create($data, 'website');

        return redirect("/s/{$school}/apply")->with('success', __('public.thanks_ref', ['ref' => $result['inquiry']->ref_no]));
    }
}
