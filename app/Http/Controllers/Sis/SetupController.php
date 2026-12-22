<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Sis\AcademicYear;
use App\Services\Sis\AcademicYears;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Setup: the setup hub and the academic years wizard (years, terms, grading periods). */
class SetupController extends Controller
{
    /** Hub cards. A card shows only when its route exists, so later lanes add their own without edits here. */
    private const CARDS = [
        ['sis.setup.years', 'years'],
        ['sis.setup.calendar', 'calendar'],
        ['sis.setup.structure', 'structure'],
        ['sis.setup.grading', 'grading'],
        ['sis.setup.attendance_codes', 'attendance_codes'],
        ['sis.setup.country', 'country'],
    ];

    public function index()
    {
        $this->must('sis_setup.view');
        $cards = [];
        foreach (self::CARDS as [$routeName, $key]) {
            if (\Illuminate\Support\Facades\Route::has($routeName)) {
                $cards[] = [
                    'href' => '/'.ltrim(\Illuminate\Support\Facades\Route::getRoutes()->getByName($routeName)->uri(), '/'),
                    'key' => $key, 'step' => count($cards) + 1, 'done' => $this->done($key),
                ];
            }
        }

        return Inertia::render('Sis/Setup/Hub', [
            'cards' => $cards,
            'canEdit' => (bool) auth('web')->user()?->can('sis_setup.edit'),
            'progress' => ['done' => collect($cards)->where('done', true)->count(), 'total' => count($cards)],
            'next' => collect($cards)->firstWhere('done', false)['key'] ?? null,
        ]);
    }

    /** Whether a setup step has anything in it for this school. All models are school scoped. */
    private function done(string $key): bool
    {
        return match ($key) {
            'years' => AcademicYear::where('status', 'active')->exists(),
            'calendar' => \App\Models\Sis\CalendarDay::exists() || \App\Models\Sis\BellSchedule::exists(),
            'structure' => \App\Models\Sis\ClassGroup::exists(),
            'grading' => \App\Models\Sis\GradingScheme::exists(),
            'attendance_codes' => \App\Models\Sis\AttendanceCode::exists(),
            'country' => \App\Models\Sis\AuthorityProfile::exists(),
            default => false,
        };
    }

    public function years()
    {
        $this->must('sis_setup.view');

        return Inertia::render('Sis/Setup/Years', [
            'years' => AcademicYear::with('campus:id,name')->withCount('terms')->orderByDesc('starts_on')->get()->map(fn (AcademicYear $y) => [
                'id' => $y->id,
                'name' => $y->name,
                'campus' => $y->campus?->name,
                'starts_on' => $y->starts_on->toDateString(),
                'ends_on' => $y->ends_on->toDateString(),
                'status' => $y->status,
                'terms' => $y->terms_count,
            ]),
            'canEdit' => (bool) auth('web')->user()?->can('sis_setup.edit'),
        ]);
    }

    public function createYear()
    {
        $this->must('sis_setup.edit');

        return Inertia::render('Sis/Setup/YearForm', [
            'year' => null,
            'campuses' => $this->campuses(),
            'preset' => \App\Support\Countries::termPreset(Tenant::school()?->country),
            'country' => Tenant::school()?->country,
        ]);
    }

    public function storeYear(Request $request)
    {
        $this->must('sis_setup.edit');
        AcademicYears::save($this->validated($request));

        return redirect()->route('sis.setup.years')->with('success', __('sis_setup.year_saved'));
    }

    public function editYear(Request $request)
    {
        $this->must('sis_setup.edit');
        $year = AcademicYear::with('terms.gradingPeriods')->findOrFail($request->route('year'));

        return Inertia::render('Sis/Setup/YearForm', ['year' => $this->yearPayload($year), 'campuses' => $this->campuses()]);
    }

    public function updateYear(Request $request)
    {
        $this->must('sis_setup.edit');
        $year = AcademicYear::findOrFail($request->route('year'));
        AcademicYears::save($this->validated($request), $year);

        return redirect()->route('sis.setup.years')->with('success', __('sis_setup.year_saved'));
    }

    private function validated(Request $request): array
    {
        $schoolId = Tenant::id();
        $data = $request->validate([
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')->where('school_id', $schoolId)],
            'name' => ['required', 'string', 'max:60'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date'],
            'status' => ['required', Rule::in(AcademicYear::STATUSES)],
            'terms' => ['present', 'array', 'max:6'],
            'terms.*.id' => ['nullable', 'integer'],
            'terms.*.name' => ['required', 'string', 'max:60'],
            'terms.*.starts_on' => ['required', 'date'],
            'terms.*.ends_on' => ['required', 'date'],
            'terms.*.grading_periods' => ['present', 'array', 'max:12'],
            'terms.*.grading_periods.*.id' => ['nullable', 'integer'],
            'terms.*.grading_periods.*.name' => ['required', 'string', 'max:60'],
            'terms.*.grading_periods.*.starts_on' => ['required', 'date'],
            'terms.*.grading_periods.*.ends_on' => ['required', 'date'],
        ]);
        $data['campus_id'] = $data['campus_id'] ?? null;

        return $data;
    }

    private function campuses(): array
    {
        return Campus::orderBy('name')->get(['id', 'name'])->all();
    }

    private function yearPayload(AcademicYear $year): array
    {
        return [
            'id' => $year->id,
            'campus_id' => $year->campus_id,
            'name' => $year->name,
            'starts_on' => $year->starts_on->toDateString(),
            'ends_on' => $year->ends_on->toDateString(),
            'status' => $year->status,
            'terms' => $year->terms->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'starts_on' => $t->starts_on->toDateString(),
                'ends_on' => $t->ends_on->toDateString(),
                'in_use' => AcademicYears::termUsage($t) > 0,
                'grading_periods' => $t->gradingPeriods->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'starts_on' => $p->starts_on->toDateString(),
                    'ends_on' => $p->ends_on->toDateString(),
                    'in_use' => AcademicYears::periodUsage($p->id) > 0,
                ])->values(),
            ])->values(),
        ];
    }
}
