<?php

namespace App\Http\Controllers\Sis;

use App\Exceptions\NoAccess;
use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Services\Sis\Attendance;
use App\Services\Sis\AttendanceCodes;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\SisSections;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/** Attendance: my registers for a day, the phone-first register, and submit. */
class AttendanceController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_attendance.view');
        $user = auth('web')->user();
        $date = $this->date($request);
        $year = Sis::currentYear();
        $campusIds = SisPolicy::campusIds($user);

        if (! $year) {
            $sections = collect();
        } elseif ($user->can('sis_attendance.view_all')) {
            $sections = SisSections::forYear($year, $campusIds);
        } else {
            $ids = StaffAssignment::where('user_id', $user->id)->onDate($date->toDateString())->whereNotNull('section_id')->pluck('section_id');
            $sections = Section::with(['grade:id,name', 'campus:id,name'])->whereIn('id', $ids)->orderBy('name')->get();
        }

        $registers = AttendanceRegister::whereIn('section_id', $sections->pluck('id'))->where('date', $date->toDateString())->where('session', 'day')->get()->keyBy('section_id');

        return Inertia::render('Sis/Attendance/Index', [
            'date' => $date->toDateString(),
            'canViewAll' => (bool) $user->can('sis_attendance.view_all'),
            'rows' => $sections->map(function (Section $s) use ($registers, $date) {
                $register = $registers->get($s->id);

                return [
                    'sectionId' => $s->id,
                    'name' => $s->name,
                    'grade' => $s->grade?->name,
                    'campus' => $s->campus?->name,
                    'status' => $register?->status === 'submitted' ? 'submitted' : ($register ? 'open' : 'not_taken'),
                    'submittedAt' => $register?->submitted_at?->format('H:i'),
                    'students' => Attendance::roster($s, $date)->count(),
                    'path' => '/attendance/register/'.$s->id.'/'.$date->toDateString(),
                ];
            })->values(),
        ]);
    }

    public function register(Request $request)
    {
        $this->mustAny(['sis_attendance.take', 'sis_attendance.amend']);
        $user = auth('web')->user();
        $section = Section::with(['grade:id,name', 'campus:id,name'])->findOrFail($request->route('section'));
        $date = $this->date($request);

        if (! Attendance::canTake($user, $section, $date)) {
            throw new NoAccess('sis_attendance.take');
        }

        $register = Attendance::open($section, $date, $user);
        $marks = $register->marks()->with('code:id,code')->get()->keyBy('student_id');

        return Inertia::render('Sis/Attendance/Register', [
            'register' => [
                'id' => $register->id,
                'date' => $register->date->toDateString(),
                'status' => $register->status,
                'submittedAt' => $register->submitted_at?->format('H:i'),
                'canChange' => Attendance::canChange($user, $register),
            ],
            'section' => ['id' => $section->id, 'name' => $section->name, 'grade' => $section->grade?->name, 'campus' => $section->campus?->name],
            'students' => Attendance::roster($section, $date)->map(function (Student $s) use ($marks) {
                $mark = $marks->get($s->id);

                return [
                    'id' => $s->id,
                    'name' => $s->fullName(),
                    'nameAr' => trim(($s->first_name_ar ?? '').' '.($s->last_name_ar ?? '')) ?: null,
                    'studentNo' => $s->student_no,
                    'code' => $mark?->code?->code ?? 'P',
                    'minutes' => $mark?->minutes,
                    'reason' => $mark?->reason,
                ];
            })->values(),
            'codes' => AttendanceCodes::forSchool()->map(fn ($c) => [
                'code' => $c->code, 'labelEn' => $c->label_en, 'labelAr' => $c->label_ar,
                'category' => $c->category, 'countsPresent' => (bool) $c->counts_present,
            ])->values(),
            'backPath' => '/attendance?date='.$date->toDateString(),
            'submitPath' => '/attendance/registers/'.$register->id.'/submit',
        ]);
    }

    public function saveMarks(Request $request)
    {
        $register = AttendanceRegister::with('section')->findOrFail($request->route('register'));
        $data = $this->validateChanges($request);

        try {
            Attendance::saveMarks($register, $data['changes'], auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['changes' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_attendance.flash_saved'));
    }

    public function submit(Request $request)
    {
        $register = AttendanceRegister::with('section')->findOrFail($request->route('register'));
        $user = auth('web')->user();
        if (! Attendance::canChange($user, $register)) {
            throw new NoAccess($register->status === 'submitted' ? 'sis_attendance.amend' : 'sis_attendance.take');
        }
        $data = $this->validateChanges($request);

        try {
            Attendance::submit($register, $user, $data['changes']);
        } catch (SisRuleException $e) {
            return back()->withErrors(['changes' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_attendance.flash_submitted'));
    }

    /** @return array{changes: list<array<string, mixed>>} */
    private function validateChanges(Request $request): array
    {
        return $request->validate([
            'changes' => ['present', 'array', 'max:200'],
            'changes.*.student_id' => ['required', 'integer'],
            'changes.*.code' => ['required', 'string', 'max:5'],
            'changes.*.minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'changes.*.reason' => ['nullable', 'string', 'max:120'],
        ]);
    }

    private function date(Request $request): Carbon
    {
        $value = (string) $request->route('date', $request->query('date', ''));

        try {
            return $value !== '' ? Carbon::createFromFormat('Y-m-d', $value)->startOfDay() : Carbon::today();
        } catch (\Throwable) {
            abort(404);
        }
    }
}
