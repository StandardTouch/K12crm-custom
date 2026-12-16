<?php

namespace App\Http\Controllers;

use App\Models\School;
use App\Services\SchoolSetup;
use App\Support\Countries;
use App\Support\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Creating a school. The first question is the country, which sets currency, VAT, time zone and language. */
class SchoolController extends Controller
{
    public function create()
    {
        $this->must('settings.edit');

        return Inertia::render('Schools/New', [
            'choices' => Countries::CHOICES,
            'gulfOthers' => collect(Countries::OTHER_GULF)->map(fn ($c) => ['code' => $c, 'name' => __('countries.'.$c)])->values(),
            'presets' => collect(Countries::PRESETS)->map(fn ($_, $c) => Countries::preset($c))->values(),
            'demoSections' => collect(DemoSeeder::SECTIONS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'country_choice' => ['required', Rule::in(Countries::CHOICES)],
            'gulf_country' => ['required_if:country_choice,other', 'nullable', Rule::in(Countries::OTHER_GULF)],
            'city' => 'required|string|max:80',
            'vat_percent' => 'nullable|numeric|min:0|max:30',
            'currency' => 'nullable|string|size:3',
            'demo_sections' => 'nullable|array',
            'demo_sections.*' => 'string',
        ]);

        $country = $data['country_choice'] === 'other' ? $data['gulf_country'] : $data['country_choice'];
        $school = SchoolSetup::create(
            [
                'name' => $data['name'],
                'country' => $country,
                'city' => $data['city'] ?? null,
                // The admin's own VAT rate wins over the country default.
                'vat_basis_points' => isset($data['vat_percent']) ? (int) round($data['vat_percent'] * 100) : null,
                'currency' => isset($data['currency']) ? strtoupper($data['currency']) : null,
            ],
            Tenant::school()->educationGroup,
            $request->user(),
        );

        $sections = array_values(array_intersect($data['demo_sections'] ?? [], array_keys(DemoSeeder::SECTIONS)));
        if ($sections) {
            (new DemoSeeder)->loadSections($school, $sections);
        }

        $request->session()->put('school_id', $school->id);

        return redirect('/s/'.$school->slug.'/settings')->with('success', __('schools.created', ['name' => $school->name]));
    }
}
