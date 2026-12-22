<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\Grade;
use App\Rules\PhoneNumber;
use App\Services\Inquiries;
use App\Support\Countries;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Validation\Rule;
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
            'phoneCountries' => Countries::phoneOptions(),
            'country' => Tenant::school()->country,
        ]);
    }

    public function store(Request $request, string $school)
    {
        // Honeypot: people never see this field. A filled one is a bot, so answer as usual and keep nothing.
        if (filled($request->input('website'))) {
            return redirect("/s/{$school}/apply")->with('success', __('public.thanks'));
        }

        $phoneCountry = $request->input('phone_country') === 'intl' ? null : ($request->input('phone_country') ?: Tenant::school()->country);
        $data = $request->validate([
            'parent_name' => 'required|string|max:120',
            'child_name' => 'required|string|max:120',
            'child_dob' => 'nullable|date|before:today',
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber($phoneCountry)],
            'phone_country' => ['nullable', Rule::in([...Countries::codes(), 'intl'])],
            'email' => 'nullable|email',
            'campus_id' => ['nullable', 'integer', new SchoolExists('campuses')],
            'grade_id' => ['nullable', 'integer', new SchoolExists('grades')],
            'language' => 'nullable|in:en,ar',
            'message' => 'nullable|string|max:900',
            'consent' => 'accepted',
        ]);

        if (filled($data['phone'] ?? null)) {
            $data['phone'] = Phone::normalise($data['phone'], $phoneCountry);
        }
        unset($data['phone_country']);
        $data['language'] = $data['language'] ?? app()->getLocale();

        $result = Inquiries::create($data, 'website');

        return redirect("/s/{$school}/apply")->with('success', __('public.thanks_ref', ['ref' => $result['inquiry']->ref_no]));
    }
}
