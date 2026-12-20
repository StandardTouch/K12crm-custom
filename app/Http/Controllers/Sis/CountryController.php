<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Sis\AuthorityProfile;
use App\Services\Sis\CountryRules;
use App\Services\Sis\Sis;
use App\Services\Sis\SisAudit;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Setup > Country rules: the authority profiles per campus and the ID types that apply. */
class CountryController extends Controller
{
    public function index()
    {
        $this->must('sis_setup.view');
        Sis::assertEnabled();
        $school = Tenant::school();
        $country = strtoupper((string) $school->country);
        $known = CountryRules::known($country);

        $profiles = AuthorityProfile::with('campus:id,name')->orderBy('effective_from')->get();

        return Inertia::render('Sis/Setup/Country', [
            'country' => $country,
            'known' => $known,
            'currency' => CountryRules::currency($country),
            'workingDays' => CountryRules::workingDaysFor($school),
            'idTypes' => collect(CountryRules::idTypes($country))->map(fn (string $t) => [
                'code' => $t, 'hint' => __('sis_country.id_hints.'.$country.'.'.$t),
            ])->values(),
            'authorities' => collect(CountryRules::authorities($country))->values(),
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'profiles' => $profiles->where('campus_id', $c->id)->values()->map(fn ($p) => $this->profile($p))->all(),
            ])->all(),
            'schoolWide' => $profiles->whereNull('campus_id')->values()->map(fn ($p) => $this->profile($p))->all(),
            'canEdit' => (bool) auth('web')->user()?->can('sis_setup.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('sis_setup.edit');
        Sis::assertEnabled();
        $country = strtoupper((string) Tenant::school()->country);
        $data = $request->validate([
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')->where('school_id', Tenant::id())],
            'authority' => ['required', Rule::in(CountryRules::authorities($country))],
            'format_version' => ['nullable', 'string', 'max:40'],
            'effective_from' => ['required', 'date'],
        ]);

        $profile = AuthorityProfile::create([
            'school_id' => Tenant::id(),
            'campus_id' => $data['campus_id'] ?? null,
            'country' => $country,
            'authority' => $data['authority'],
            'format_version' => $data['format_version'] ?: 'unverified',
            'effective_from' => $data['effective_from'],
            'is_active' => true,
            'is_demo' => false,
        ]);
        SisAudit::record('setup.authority.create', $profile, null, $profile->toArray());

        return back()->with('success', __('sis_country.saved'));
    }

    public function update(Request $request)
    {
        $this->must('sis_setup.edit');
        Sis::assertEnabled();
        $profile = AuthorityProfile::findOrFail($request->route('profile'));
        $data = $request->validate([
            'format_version' => ['required', 'string', 'max:40'],
            'effective_from' => ['required', 'date'],
            'is_active' => ['boolean'],
        ]);
        $before = $profile->toArray();
        $profile->fill($data + ['is_active' => $request->boolean('is_active')])->save();
        SisAudit::record('setup.authority.update', $profile, $before, $profile->fresh()->toArray());

        return back()->with('success', __('sis_country.saved'));
    }

    private function profile(AuthorityProfile $p): array
    {
        return [
            'id' => $p->id,
            'authority' => $p->authority,
            'format_version' => $p->format_version,
            'effective_from' => $p->effective_from->toDateString(),
            'is_active' => $p->is_active,
        ];
    }
}
