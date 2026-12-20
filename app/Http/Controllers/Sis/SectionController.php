<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\Sis\SectionPlacement;
use App\Models\User;
use App\Services\Sis\Attendance;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisSections;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Sections of the active year: the roster on a date, the homeroom teacher, and the assign picker. */
class SectionController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_students.view');
        $user = auth('web')->user();
        $year = Sis::currentYear();
        $today = Carbon::today()->toDateString();
        $campusIds = SisPolicy::campusIds($user);

        $rows = $year ? SisSections::forYear($year, $campusIds)->map(function (Section $s) use ($today) {
            $home = SisSections::homeroomOn($s, $today);

            return [
                'id' => $s->id,
                'name' => $s->name,
                'grade' => $s->grade?->name,
                'campus' => $s->campus?->name,
                'seats' => (int) $s->max_seats,
                'placed' => SectionPlacement::onDate($today)->where('section_id', $s->id)->count(),
                'homeroom' => $home?->user?->name,
            ];
        })->values() : collect();

        return Inertia::render('Sis/Sections/Index', [
            'year' => $year ? ['id' => $year->id, 'name' => $year->name] : null,
            'rows' => $rows,
            'date' => $today,
        ]);
    }

    public function show(Request $request)
    {
        $this->must('sis_students.view');
        $user = auth('web')->user();
        $section = Section::with(['grade:id,name', 'campus:id,name', 'room:id,name'])->findOrFail($request->route('section'));
        $campusIds = SisPolicy::campusIds($user);
        if ($campusIds !== null && ! in_array($section->campus_id, $campusIds, true)) {
            abort(404);
        }

        $date = $this->date($request);
        $visible = SisPolicy::visibleStudentIds($user);
        $roster = Attendance::roster($section, $date)
            ->filter(fn ($s) => $visible === null || in_array($s->id, $visible, true))
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->fullName(),
                'nameAr' => trim(($s->first_name_ar ?? '').' '.($s->last_name_ar ?? '')) ?: null,
                'studentNo' => $s->student_no,
            ])->values();

        $home = SisSections::homeroomOn($section, $date->toDateString());
        $canAssign = (bool) $user->can('sis_setup.edit');

        return Inertia::render('Sis/Sections/Show', [
            'section' => [
                'id' => $section->id,
                'name' => $section->name,
                'grade' => $section->grade?->name,
                'campus' => $section->campus?->name,
                'room' => $section->room?->name,
                'seats' => (int) $section->max_seats,
            ],
            'date' => $date->toDateString(),
            'roster' => $roster,
            'homeroom' => $home ? ['id' => $home->user_id, 'name' => $home->user?->name, 'startsOn' => $home->starts_on->toDateString()] : null,
            'canAssign' => $canAssign,
            'teachers' => $canAssign ? SisSections::teacherOptions()->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values() : [],
        ]);
    }

    public function assignHomeroom(Request $request)
    {
        $this->must('sis_setup.edit');
        $section = Section::findOrFail($request->route('section'));
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::in(SisSections::teacherOptions()->pluck('id')->all())],
            'starts_on' => ['required', 'date'],
        ]);

        SisSections::assignHomeroom($section, User::findOrFail($data['user_id']), Carbon::parse($data['starts_on']), auth('web')->user());

        return back()->with('success', __('sis_students.flash_homeroom'));
    }

    private function date(Request $request): Carbon
    {
        $value = $request->query('date');

        return $value ? Carbon::parse($value)->startOfDay() : Carbon::today();
    }
}
