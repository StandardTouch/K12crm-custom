<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\Grade;
use App\Services\Inquiries;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Rules\SchoolExists;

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
        $data = $request->validate([
            'parent_name' => 'required|string|max:120',
            'child_name' => 'required|string|max:120',
            'child_dob' => 'nullable|date|before:today',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email',
            'campus_id' => ['nullable', 'integer', new SchoolExists('campuses')],
            'grade_id' => ['nullable', 'integer', new SchoolExists('grades')],
            'language' => 'nullable|in:en,ar',
            'message' => 'nullable|string|max:900',
            'consent' => 'accepted',
        ]);

        $result = Inquiries::create($data, 'website');

        return redirect("/s/{$school}/apply")->with('success', 'Thank you. Your reference is '.$result['inquiry']->ref_no.'.');
    }
}
