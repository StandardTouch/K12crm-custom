<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Section;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\Enrollment;
use App\Models\Sis\SectionPlacement;
use App\Models\Student;
use App\Services\Sis\Sis;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\SisSections;
use App\Services\Sis\Students;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Section placement: place one grade's unplaced students into sections, many at a time. */
class PlacementController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_students.edit');
        Sis::assertEnabled();
        $user = auth('web')->user();
        $query = $request->validate([
            'year_id' => ['nullable', 'integer'],
            'campus_id' => ['nullable', 'integer'],
            'grade_id' => ['nullable', 'integer'],
        ]);

        $open = fn () => AcademicYear::whereIn('status', ['active', 'draft']);
        $year = ! empty($query['year_id'])
            ? $open()->findOrFail($query['year_id'])
            : (Sis::currentYear() ?? $open()->orderByDesc('starts_on')->first());

        // Another school's campus, or one outside a limited user's campuses, is not in this list: 404.
        $campusIds = SisPolicy::campusIds($user);
        $campuses = Campus::when($campusIds !== null, fn ($q) => $q->whereIn('id', $campusIds))->orderBy('name')->get(['id', 'name']);
        $campus = ! empty($query['campus_id'])
            ? ($campuses->firstWhere('id', (int) $query['campus_id']) ?? abort(404))
            : $campuses->first();
        $grade = ! empty($query['grade_id']) ? Grade::findOrFail($query['grade_id']) : null;

        $date = $year ? Students::startDateFor($year)->toDateString() : null;
        $unplaced = collect();
        $sections = collect();

        if ($year && $campus && $grade) {
            $unplaced = Enrollment::with('student:id,school_id,family_id,student_no,first_name,last_name,first_name_ar,last_name_ar')
                ->where('academic_year_id', $year->id)->where('campus_id', $campus->id)->where('grade_id', $grade->id)
                ->where('status', 'active')
                ->whereNotIn('id', SectionPlacement::query()->onDate($date)->select('enrollment_id'))
                ->orderBy('id')->get()
                ->filter(fn (Enrollment $e) => $e->student && SisPolicy::canSeeStudent($user, $e->student))
                ->map(fn (Enrollment $e) => [
                    'studentId' => $e->student_id,
                    'enrollmentId' => $e->id,
                    'studentNo' => $e->student->student_no,
                    'name' => $e->student->fullName(),
                    'nameAr' => trim(($e->student->first_name_ar ?? '').' '.($e->student->last_name_ar ?? '')) ?: null,
                ])
                ->values();

            $rows = SisSections::forPlacement($year, $campus->id, $grade->id);
            $placed = SectionPlacement::query()->onDate($date)->whereIn('section_id', $rows->pluck('id'))
                ->reorder()->selectRaw('section_id, count(*) as n')->groupBy('section_id')->pluck('n', 'section_id');
            // Same rule as Students::seatsUsed, counted in one query.
            $sections = $rows->map(function (Section $s) use ($placed) {
                $used = max((int) ($placed[$s->id] ?? 0), (int) $s->enrolled);

                return ['id' => $s->id, 'name' => $s->name, 'max' => (int) $s->max_seats, 'used' => $used, 'free' => max(0, (int) $s->max_seats - $used)];
            })->values();
        }

        return Inertia::render('Sis/Students/Placement', [
            'year' => $year ? ['id' => $year->id, 'name' => $year->name] : null,
            'years' => $open()->orderByDesc('starts_on')->get(['id', 'name', 'status']),
            'campuses' => $campuses,
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'filters' => ['year_id' => $year?->id, 'campus_id' => $campus?->id, 'grade_id' => $grade?->id],
            'date' => $date,
            'unplaced' => $unplaced,
            'sections' => $sections,
            'canSeats' => (bool) $user->can('seats.view'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('sis_students.edit');
        Sis::assertEnabled();
        $user = auth('web')->user();
        $data = $request->validate([
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', Tenant::id())],
            'student_ids' => ['required', 'array', 'min:1', 'max:200'],
            'student_ids.*' => ['integer', 'distinct'],
            'starts_on' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        $section = Section::findOrFail($data['section_id']);
        $campusIds = SisPolicy::campusIds($user);
        abort_if($campusIds !== null && ! in_array((int) $section->campus_id, array_map('intval', $campusIds), true), 404);

        // Every student is checked before any is placed, so a bad id changes nothing.
        $students = collect($data['student_ids'])->map(function ($id) use ($user) {
            $student = Student::findOrFail($id);
            abort_unless(SisPolicy::canSeeStudent($user, $student), 404);

            return $student;
        });

        $placed = 0;
        $refused = [];
        foreach ($students as $student) {
            try {
                Students::place($student, $section, Carbon::parse($data['starts_on']), $user, $data['reason'] ?? null);
                $placed++;
            } catch (SisRuleException $e) {
                $refused[] = $student->fullName().': '.$e->getMessage();
            }
        }

        $response = back()->with('success', __('sis_placement.flash_result', ['placed' => $placed, 'refused' => count($refused)]));

        return $refused ? $response->withErrors(['placement' => implode("\n", $refused)]) : $response;
    }
}
