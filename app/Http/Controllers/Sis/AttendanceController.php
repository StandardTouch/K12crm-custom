<?php

namespace App\Http\Controllers\Sis;

use App\Exceptions\NoAccess;
use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\Sis\AbsenceRequest;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\Period;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Services\Sis\Attendance;
use App\Services\Sis\AttendanceCodes;
use App\Notifications\Sis\RegisterOverdue;
use App\Services\Sis\AttendanceSchemes;
use App\Services\Sis\SchoolCalendar;
use App\Support\Tenant;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\SisSections;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/**
 * Attendance: my registers for a day (by section and session, or by class group and period), the
 * phone-first register, amendments with a reason, and submit.
 */
class AttendanceController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_attendance.view');
        $user = auth('web')->user();
        $date = $this->date($request);
        $year = Sis::currentYear();
        $campusIds = SisPolicy::campusIds($user);
        $day = $date->toDateString();

        $sections = collect();
        if ($year) {
            if ($user->can('sis_attendance.view_all')) {
                $sections = SisSections::forYear($year, $campusIds);
            } else {
                $ids = StaffAssignment::where('user_id', $user->id)->onDate($day)->whereNotNull('section_id')->pluck('section_id');
                $sections = Section::with(['grade:id,name', 'campus:id,name'])->whereIn('id', $ids)->orderBy('name')->get();
            }
        }

        $rows = [];
        $registers = AttendanceRegister::whereIn('section_id', $sections->pluck('id'))->where('date', $day)->get();
        foreach ($sections as $s) {
            foreach (AttendanceSchemes::sessionsFor(AttendanceSchemes::forCampus($s->campus_id)) as $session) {
                $register = $registers->first(fn ($r) => $r->section_id === $s->id && $r->session === $session);
                $rows[] = $this->row($register, $date, $s->campus_id, ['section_id' => $s->id, 'class_group_id' => null, 'period_id' => null, 'session' => $session], [
                    'key' => $s->id.'-'.$session,
                    'sectionId' => $s->id,
                    'name' => $s->name.($session === 'day' ? '' : ' · '.strtoupper($session)),
                    'grade' => $s->grade?->name,
                    'campus' => $s->campus?->name,
                    'students' => Attendance::roster($s, $date)->count(),
                    'path' => '/attendance/register/'.$s->id.'/'.$day.($session === 'day' ? '' : '?session='.$session),
                ]);
            }
        }

        $periodRows = [];
        if ($year) {
            $groupRegisters = AttendanceRegister::whereNotNull('class_group_id')->where('date', $day)->get();
            foreach (AttendanceSchemes::periodChoices($user, $date) as $choice) {
                $register = $groupRegisters->first(fn ($r) => $r->class_group_id === $choice['class_group_id'] && $r->session === 'p'.$choice['period_id']);
                $periodRows[] = $this->row($register, $date, null, ['section_id' => null, 'class_group_id' => $choice['class_group_id'], 'period_id' => $choice['period_id'], 'session' => 'p'.$choice['period_id']], [
                    'cover' => $choice['cover'] ?? false,
                    'key' => $choice['class_group_id'].'-'.$choice['period_id'],
                    'name' => $choice['class_group'].' · '.$choice['period'],
                    'grade' => $choice['starts'].'–'.$choice['ends'],
                    'campus' => null,
                    'students' => null,
                    'path' => '/attendance/period/'.$choice['class_group_id'].'/'.$choice['period_id'].'/'.$day,
                ]);
            }
        }

        return Inertia::render('Sis/Attendance/Index', [
            'date' => $day,
            'canViewAll' => (bool) $user->can('sis_attendance.view_all'),
            'rows' => $rows,
            'periodRows' => $periodRows,
            'overdueCount' => collect($rows)->concat($periodRows)->where('overdue', true)->count(),
            'closedReason' => SchoolCalendar::closedReason($date, null),
            'isFuture' => $day > Carbon::now(AttendanceSchemes::timezone())->toDateString(),
        ]);
    }

    public function register(Request $request)
    {
        $this->mustAny(['sis_attendance.take', 'sis_attendance.amend', 'sis_attendance.amend_own']);
        $user = auth('web')->user();
        $section = Section::with(['grade:id,name', 'campus:id,name'])->findOrFail($request->route('section'));
        $date = $this->date($request);

        if (! Attendance::canTake($user, $section, $date)) {
            throw new NoAccess('sis_attendance.take');
        }

        $allowed = AttendanceSchemes::sessionsFor(AttendanceSchemes::forCampus($section->campus_id));
        $session = (string) $request->query('session', $allowed[0] ?? '');
        if (! in_array($session, $allowed, true)) {
            abort(404);
        }

        try {
            $register = Attendance::open($section, $date, $user, $session);
        } catch (SisRuleException $e) {
            return redirect($this->base($request).'/sis/attendance?date='.$date->toDateString())->with('error', $e->getMessage());
        }

        return $this->renderRegister($register, $user, $section, null);
    }

    public function registerPeriod(Request $request)
    {
        $this->mustAny(['sis_attendance.take', 'sis_attendance.amend', 'sis_attendance.amend_own']);
        $user = auth('web')->user();
        $group = ClassGroup::with('section.grade:id,name', 'section.campus:id,name')->findOrFail($request->route('group'));
        $period = Period::findOrFail($request->route('period'));
        $date = $this->date($request);

        try {
            $register = Attendance::openPeriod($group, $period, $date, $user);
        } catch (SisRuleException $e) {
            return redirect($this->base($request).'/sis/attendance?date='.$date->toDateString())->with('error', $e->getMessage());
        }

        return $this->renderRegister($register, $user, null, $group);
    }

    public function show(Request $request)
    {
        $this->mustAny(['sis_attendance.take', 'sis_attendance.amend', 'sis_attendance.amend_own']);
        $user = auth('web')->user();
        $register = AttendanceRegister::with(['section.grade:id,name', 'section.campus:id,name', 'classGroup', 'period'])->findOrFail($request->route('register'));
        if (! Attendance::canChange($user, $register) && ! $this->canSeeRegister($user, $register)) {
            throw new NoAccess('sis_attendance.take');
        }

        return $this->renderRegister($register, $user, $register->section, $register->classGroup);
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

    /** The attendance office reminds the teachers of a register that is late. */
    public function remind(Request $request)
    {
        $this->must('sis_attendance.view_all');
        $data = $request->validate([
            'section_id' => ['nullable', 'integer', 'required_without:class_group_id'],
            'class_group_id' => ['nullable', 'integer'],
            'period_id' => ['nullable', 'integer', 'required_with:class_group_id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'session' => ['required', 'string', 'max:10'],
        ]);

        $section = ! empty($data['section_id']) ? Section::findOrFail($data['section_id']) : null;
        $group = $section ? null : ClassGroup::findOrFail($data['class_group_id']);
        $period = $section ? null : Period::findOrFail($data['period_id']);
        $session = $period ? AttendanceSchemes::periodSession($period) : $data['session'];
        $campusId = ($section ?? $group)->campus_id;
        abort_unless($period || in_array($session, AttendanceSchemes::sessionsFor(AttendanceSchemes::forCampus($campusId)), true), 404);
        // Same rule as opening a register: no future dates and no closed days.
        if ($data['date'] > Carbon::now(AttendanceSchemes::timezone())->toDateString()) {
            return back()->with('error', __('sis_attendance.error_future_date'));
        }
        if ($reason = SchoolCalendar::closedReason($data['date'], $campusId)) {
            return back()->with('error', __('sis_attendance.error_not_school_day', ['reason' => $reason]));
        }

        $register = AttendanceRegister::firstOrCreate(
            ['section_id' => $section?->id, 'class_group_id' => $group?->id, 'date' => $data['date'], 'session' => $session],
            ['school_id' => Tenant::id(), 'status' => 'open', 'period_id' => $period?->id]
        );
        AttendanceSchemes::teachersFor($register)->each(fn ($teacher) => $teacher->notify(new RegisterOverdue($register)));

        return back()->with('success', __('sis_attendance.flash_reminded'));
    }

    private function base(Request $request): string
    {
        $slug = $request->route('school');
        $slug = $slug instanceof \App\Models\School ? $slug->slug : $slug;

        return $slug ? '/s/'.$slug : '';
    }

    /** Renders the register page for a section or a class group register. */
    private function renderRegister(AttendanceRegister $register, $user, ?Section $section, ?ClassGroup $group)
    {
        $date = $register->date->copy();
        $section ??= $register->section;
        $section?->loadMissing(['grade:id,name', 'campus:id,name']);
        $period = $register->period;
        $roster = Attendance::rosterFor($register, $date);
        $marks = $register->marks()->with(['code:id,code', 'changes' => fn ($q) => $q->latest('id')->limit(5), 'changes.oldCode:id,code', 'changes.newCode:id,code', 'changes.user:id,name'])
            ->get()->keyBy('student_id');
        $requests = AbsenceRequest::whereIn('student_id', $roster->pluck('id'))
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('date_from', '<=', $date->toDateString())->whereDate('date_to', '>=', $date->toDateString())
            ->get()->groupBy('student_id');
        $submitted = $register->status === 'submitted';

        return Inertia::render('Sis/Attendance/Register', [
            'register' => [
                'id' => $register->id,
                'date' => $date->toDateString(),
                'status' => $register->status === 'open' && $register->overdue_flagged_at ? 'overdue' : $register->status,
                'session' => $register->session,
                'periodName' => $period?->name,
                'periodStart' => $period ? substr((string) $period->starts_at, 0, 5) : null,
                'periodEnd' => $period ? substr((string) $period->ends_at, 0, 5) : null,
                'submittedAt' => $register->submitted_at?->format('H:i'),
                'canChange' => Attendance::canChange($user, $register),
                'reasonRequired' => $submitted,
                'version' => (int) $register->version,
                'cutoffAt' => AttendanceSchemes::cutoffAt($register)?->format('H:i'),
            ],
            'section' => $group
                ? ['id' => null, 'name' => $group->name, 'grade' => null, 'campus' => null]
                : ['id' => $section?->id, 'name' => $section?->name, 'grade' => $section?->grade?->name, 'campus' => $section?->campus?->name],
            'students' => $roster->map(function (Student $s) use ($marks, $requests) {
                $mark = $marks->get($s->id);
                $request = $requests->get($s->id)?->sortByDesc('id')->first();

                return [
                    'id' => $s->id,
                    'name' => $s->fullName(),
                    'nameAr' => trim(($s->first_name_ar ?? '').' '.($s->last_name_ar ?? '')) ?: null,
                    'studentNo' => $s->student_no,
                    'code' => $mark?->code?->code ?? 'P',
                    'minutes' => $mark?->minutes,
                    'reason' => $mark?->reason,
                    'history' => $mark ? $mark->changes->map(fn ($c) => [
                        'from' => $c->oldCode?->code, 'to' => $c->newCode?->code, 'reason' => $c->reason,
                        'by' => $c->user?->name, 'at' => $c->created_at?->format('d M H:i'),
                    ])->values() : [],
                    'absenceRequest' => $request ? [
                        'id' => $request->id, 'reason' => $request->reason, 'status' => $request->status,
                        'from' => $request->date_from->toDateString(), 'to' => $request->date_to->toDateString(),
                    ] : null,
                ];
            })->values(),
            'codes' => AttendanceCodes::forSchool()->map(fn ($c) => [
                'code' => $c->code, 'labelEn' => $c->label_en, 'labelAr' => $c->label_ar,
                'category' => $c->category, 'countsPresent' => (bool) $c->counts_present, 'isActive' => (bool) $c->is_active,
            ])->values(),
            'backPath' => '/attendance?date='.$date->toDateString(),
            'submitPath' => '/attendance/registers/'.$register->id.'/submit',
            'marksPath' => '/attendance/registers/'.$register->id.'/marks',
        ]);
    }

    /** A teacher who cannot change a register may still see it read-only when it belongs to their class. */
    private function canSeeRegister($user, AttendanceRegister $register): bool
    {
        return $user->can('sis_attendance.view_all')
            || ($register->section_id && StaffAssignment::where('user_id', $user->id)->where('section_id', $register->section_id)->exists())
            || ($register->class_group_id && StaffAssignment::where('user_id', $user->id)->where('class_group_id', $register->class_group_id)->exists())
            || ($register->class_group_id && $register->classGroup && Attendance::covers($user, $register->classGroup, $register->date, $register->period_id));
    }

    /** One line on the attendance list. */
    private function row(?AttendanceRegister $register, Carbon $date, ?int $campusId, array $probe, array $base): array
    {
        $status = $register?->status === 'submitted' ? 'submitted' : ($register ? 'open' : 'not_taken');
        $overdue = $register && $register->status === 'open' && $register->overdue_flagged_at !== null;
        $label = $overdue ? 'overdue' : $status;
        if (! $register && $date->toDateString() <= Carbon::now(AttendanceSchemes::timezone())->toDateString()
            && SchoolCalendar::isSchoolDay($date, $campusId)) {
            $transient = new AttendanceRegister(['date' => $date->toDateString(), 'session' => $probe['session'], 'period_id' => $probe['period_id'], 'status' => 'open']);
            $overdue = AttendanceSchemes::isOverdue($transient);
        }

        return $base + [
            'remind' => $probe,
            'status' => $label,
            'overdue' => $overdue,
            'submittedAt' => $register?->submitted_at?->format('H:i'),
            'registerId' => $register?->id,
        ];
    }

    /** @return array{changes: list<array<string, mixed>>} */
    private function validateChanges(Request $request): array
    {
        return $request->validate([
            'changes' => ['present', 'array', 'max:200'],
            'changes.*.student_id' => ['required', 'integer'],
            'changes.*.code' => ['required', 'string', 'max:5'],
            'changes.*.minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'changes.*.reason' => ['nullable', 'string', 'max:255'],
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
