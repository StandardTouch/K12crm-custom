<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Sis\AttendanceCode;
use App\Services\Sis\Attendance;
use App\Services\Sis\AttendanceSchemes;
use App\Services\Sis\Sis;
use App\Services\Sis\SisAudit;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Setup > Attendance codes: the school's codes, each campus's scheme, and the overdue cut-offs. */
class AttendanceSetupController extends Controller
{
    public function index()
    {
        $this->must('sis_setup.view');
        Sis::assertEnabled();
        $school = Tenant::school();

        return Inertia::render('Sis/Setup/AttendanceCodes', [
            'codes' => AttendanceCode::orderBy('sort')->orderBy('id')->get()->map(fn (AttendanceCode $c) => $this->codeRow($c))->values(),
            'categories' => AttendanceCode::CATEGORIES,
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->map(fn (Campus $c) => [
                'id' => $c->id, 'name' => $c->name, 'scheme' => AttendanceSchemes::forCampus($c->id),
            ])->values(),
            'schemes' => AttendanceSchemes::SCHEMES,
            'settings' => [
                'cutoffDay' => $school->setting('sis.attendance.cutoff.day', AttendanceSchemes::DEFAULT_CUTOFFS['day']),
                'cutoffAm' => $school->setting('sis.attendance.cutoff.am', AttendanceSchemes::DEFAULT_CUTOFFS['am']),
                'cutoffPm' => $school->setting('sis.attendance.cutoff.pm', AttendanceSchemes::DEFAULT_CUTOFFS['pm']),
                'cutoffAfterPeriod' => (int) $school->setting('sis.attendance.cutoff_after_period', AttendanceSchemes::DEFAULT_AFTER_PERIOD),
                'amendWindowDays' => (int) $school->setting('sis.attendance.amend_window_days', Attendance::DEFAULT_AMEND_WINDOW_DAYS),
            ],
            'canEdit' => (bool) auth('web')->user()?->can('sis_setup.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $this->validated($request, null);
        $code = AttendanceCode::create($data + ['school_id' => Tenant::id(), 'is_demo' => false]);
        SisAudit::record('attendance_code.create', $code, null, $data, 'ui');

        return back()->with('success', __('sis_attendance.setup_saved'));
    }

    public function update(Request $request)
    {
        $this->must('sis_setup.edit');
        $code = AttendanceCode::findOrFail($request->route('code'));
        $before = $code->only(['label_en', 'label_ar', 'category', 'counts_present', 'is_active', 'sort']);
        $data = $this->validated($request, $code);
        unset($data['code']);
        $code->update($data);
        SisAudit::record('attendance_code.update', $code, $before, $data, 'ui');

        return back()->with('success', __('sis_attendance.setup_saved'));
    }

    public function scheme(Request $request)
    {
        $this->must('sis_setup.edit');
        $campus = Campus::findOrFail($request->route('campus'));
        $data = $request->validate(['scheme' => ['required', Rule::in(AttendanceSchemes::SCHEMES)]]);
        $before = AttendanceSchemes::forCampus($campus->id);
        AttendanceSchemes::setForCampus($campus, $data['scheme']);
        SisAudit::record('attendance_scheme.update', $campus, ['scheme' => $before], ['scheme' => $data['scheme']], 'ui');

        return back()->with('success', __('sis_attendance.setup_saved'));
    }

    public function settings(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'cutoffDay' => ['required', 'date_format:H:i'],
            'cutoffAm' => ['required', 'date_format:H:i'],
            'cutoffPm' => ['required', 'date_format:H:i'],
            'cutoffAfterPeriod' => ['required', 'integer', 'min:0', 'max:240'],
            'amendWindowDays' => ['nullable', 'integer', 'min:0', 'max:60'],
        ]);
        $school = Tenant::school();
        $settings = $school->settings ?? [];
        data_set($settings, 'sis.attendance.cutoff.day', $data['cutoffDay']);
        data_set($settings, 'sis.attendance.cutoff.am', $data['cutoffAm']);
        data_set($settings, 'sis.attendance.cutoff.pm', $data['cutoffPm']);
        data_set($settings, 'sis.attendance.cutoff_after_period', $data['cutoffAfterPeriod']);
        if (isset($data['amendWindowDays'])) {
            data_set($settings, 'sis.attendance.amend_window_days', (int) $data['amendWindowDays']);
        }
        $school->forceFill(['settings' => $settings])->save();
        SisAudit::record('attendance_settings.update', $school, null, $data, 'ui');

        return back()->with('success', __('sis_attendance.setup_saved'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?AttendanceCode $existing): array
    {
        $schoolId = Tenant::id();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:5', 'regex:/^[A-Z0-9]+$/', $existing
                ? Rule::in([$existing->code])
                : Rule::unique('sis_attendance_codes', 'code')->where('school_id', $schoolId)],
            'label_en' => ['required', 'string', 'max:60'],
            'label_ar' => ['required', 'string', 'max:60'],
            'category' => ['required', Rule::in(AttendanceCode::CATEGORIES)],
            'counts_present' => ['boolean'],
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);
        $data['counts_present'] = (bool) ($data['counts_present'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);
        $data['sort'] = (int) ($data['sort'] ?? ($existing?->sort ?? 99));

        return $data;
    }

    private function codeRow(AttendanceCode $c): array
    {
        return [
            'id' => $c->id, 'code' => $c->code, 'labelEn' => $c->label_en, 'labelAr' => $c->label_ar,
            'category' => $c->category, 'countsPresent' => (bool) $c->counts_present, 'isActive' => (bool) $c->is_active,
            'sort' => (int) $c->sort, 'isDemo' => (bool) $c->is_demo,
        ];
    }
}
