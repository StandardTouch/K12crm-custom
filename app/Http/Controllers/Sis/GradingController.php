<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Curriculum;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\GradingScheme;
use App\Services\Sis\Grading;
use App\Services\Sis\Sis;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Setup > Grading: schemes from presets, their bands, and a band preview for a typed percentage. */
class GradingController extends Controller
{
    public function index()
    {
        $this->must('sis_setup.view');
        Sis::assertEnabled();

        return Inertia::render('Sis/Setup/Grading', [
            'schemes' => GradingScheme::with('campus:id,name', 'curriculum:id,name_en')->orderBy('name')->orderByDesc('version')->get()
                ->map(fn (GradingScheme $s) => $this->summary($s))->values(),
            'presets' => collect(Grading::PRESETS)->map(fn ($p, $code) => ['code' => $code, 'name' => $p['name'], 'type' => $p['type']])->values(),
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->all(),
            'curricula' => Curriculum::orderBy('name_en')->get(['id', 'name_en'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name_en])->all(),
            'years' => AcademicYear::orderByDesc('starts_on')->get(['id', 'name'])->all(),
            'canEdit' => (bool) auth('web')->user()?->can('sis_setup.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate($this->scopeRules() + [
            'preset' => ['required', Rule::in(array_keys(Grading::PRESETS))],
            'name' => ['nullable', 'string', 'max:120'],
        ]);
        $scheme = Grading::createFromPreset($data['preset'], $data);

        return redirect()->to($this->base($request).'/sis/setup/grading/'.$scheme->id.'/edit')->with('success', __('sis_grading.saved'));
    }

    public function edit(Request $request)
    {
        $this->must('sis_setup.view');
        $scheme = GradingScheme::with('campus:id,name', 'curriculum:id,name_en')->findOrFail($request->route('scheme'));

        return Inertia::render('Sis/Setup/GradingEdit', [
            'scheme' => $this->detail($scheme),
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->all(),
            'curricula' => Curriculum::orderBy('name_en')->get(['id', 'name_en'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name_en])->all(),
            'years' => AcademicYear::orderByDesc('starts_on')->get(['id', 'name'])->all(),
            'canEdit' => (bool) auth('web')->user()?->can('sis_setup.edit'),
        ]);
    }

    public function update(Request $request)
    {
        $this->must('sis_setup.edit');
        $scheme = GradingScheme::findOrFail($request->route('scheme'));
        $data = $request->validate($this->scopeRules() + [
            'name' => ['required', 'string', 'max:120'],
            'rounding_decimals' => ['required', 'integer', 'between:0,4'],
            'rounding_mode' => ['required', Rule::in(['half_up', 'half_down'])],
            'pass_mark' => ['nullable', 'numeric', 'between:0,100'],
            'bands' => ['required', 'array', 'min:1', 'max:30'],
            'bands.*.min' => ['required', 'numeric', 'between:0,100'],
            'bands.*.max' => ['required', 'numeric', 'between:0,100'],
            'bands.*.label' => ['required', 'string', 'max:60'],
            'bands.*.label_ar' => ['nullable', 'string', 'max:60'],
            'bands.*.points' => ['nullable', 'numeric'],
        ]);
        $saved = Grading::save($scheme, $data);

        $message = $saved->id === $scheme->id ? __('sis_grading.saved') : __('sis_grading.new_version', ['version' => $saved->version]);

        return redirect()->to($this->base($request).'/sis/setup/grading')->with('success', $message);
    }

    /** JSON for the preview: the band a typed percentage falls in. */
    public function band(Request $request)
    {
        $this->must('sis_setup.view');
        $scheme = GradingScheme::findOrFail($request->route('scheme'));
        $data = $request->validate(['percent' => ['required', 'numeric', 'between:0,100']]);

        return response()->json([
            'rounded' => Grading::round($scheme, (float) $data['percent']),
            'band' => Grading::band($scheme, (float) $data['percent']),
        ]);
    }

    private function scopeRules(): array
    {
        $schoolId = Tenant::id();

        return [
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')->where('school_id', $schoolId)],
            'curriculum_id' => ['nullable', 'integer', Rule::exists('curricula', 'id')->where('school_id', $schoolId)],
            'academic_year_id' => ['nullable', 'integer', Rule::exists('sis_academic_years', 'id')->where('school_id', $schoolId)],
        ];
    }

    /** The schoolBase prefix (/s/{school} on the scoped mount, empty otherwise), so redirects keep the URL. */
    private function base(Request $request): string
    {
        $school = $request->route('school');

        return $school ? '/s/'.(is_object($school) ? $school->slug : $school) : '';
    }

    private function summary(GradingScheme $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'type' => $s->type,
            'preset' => $s->preset,
            'version' => $s->version,
            'locked' => $s->isLocked(),
            'is_active' => $s->is_active,
            'campus' => $s->campus?->name,
            'curriculum' => $s->curriculum?->name_en,
        ];
    }

    private function detail(GradingScheme $s): array
    {
        return $this->summary($s) + [
            'campus_id' => $s->campus_id,
            'curriculum_id' => $s->curriculum_id,
            'academic_year_id' => $s->academic_year_id,
            'rounding_decimals' => (int) $s->rounding_decimals,
            'rounding_mode' => $s->rounding_mode,
            'pass_mark' => $s->pass_mark,
            'bands' => collect($s->bands ?? [])->sortByDesc('min')->values()->map(fn ($b) => [
                'min' => (float) $b['min'], 'max' => (float) $b['max'], 'label' => $b['label'],
                'label_ar' => $b['label_ar'] ?? '', 'points' => $b['points'] ?? null,
            ])->all(),
        ];
    }
}
