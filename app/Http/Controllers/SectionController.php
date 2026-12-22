<?php

namespace App\Http\Controllers;

use App\Models\Campus;
use App\Models\Grade;
use App\Models\Section;
use App\Models\User;
use App\Rules\SchoolExists;
use App\Rules\SchoolStaff;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Seats > Sections: the classes within a grade on a campus, their seats, teachers and who is in each. */
class SectionController extends Controller
{
    public function index(Request $request)
    {
        $this->must('seats.view');
        $year = (int) ($request->input('year') ?: now()->addYear()->year);

        return Inertia::render('Seats/Sections', [
            'year' => $year,
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name']),
            'teachers' => User::query()->staffOf(Tenant::id())->orderBy('users.name')->get(['users.id', 'users.name']),
            'sections' => Section::with(['campus', 'grade', 'teacher'])->where('academic_year', $year)->orderBy('grade_id')->orderBy('name')->get()->map(fn (Section $s) => [
                'id' => $s->id, 'campus' => $s->campus->name, 'grade' => $s->grade->name, 'name' => $s->name,
                'max' => $s->max_seats, 'enrolled' => $s->enrolled, 'free' => $s->free(),
                'teacher' => $s->teacher?->name,
                'students' => \App\Models\Application::where('section_id', $s->id)->with('student')->get()->map(fn ($a) => $a->student->fullName())->values(),
            ]),
            'canEdit' => (bool) auth('web')->user()?->can('seats.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('seats.edit');
        $data = $request->validate([
            'campus_id' => ['required', 'integer', new SchoolExists('campuses')], 'grade_id' => ['required', 'integer', new SchoolExists('grades')],
            'academic_year' => 'required|integer|min:2000|max:2100', 'name' => 'required|string|max:40',
            'max_seats' => 'required|integer|min:1|max:500', 'teacher_id' => ['nullable', 'integer', new SchoolStaff],
        ]);
        try {
            Section::create($data);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return back()->withErrors(['name' => __('seats.section_exists')])->withInput();
        }

        return $this->ok(__('seats.section_added'));
    }

    public function update(Request $request, Section $section)
    {
        $this->must('seats.edit');
        $data = $request->validate(['max_seats' => 'required|integer|min:1|max:500', 'teacher_id' => ['nullable', 'integer', new SchoolStaff]]);
        if ($data['max_seats'] < $section->enrolled) {
            return back()->withErrors(['max_seats' => __('seats.seats_below_enrolled', ['count' => $section->enrolled])]);
        }
        $section->update($data);

        return $this->ok(__('seats.section_saved'));
    }

    public function destroy(Section $section)
    {
        $this->must('seats.edit');
        if ($section->enrolled > 0) {
            return back()->withErrors(['section' => __('seats.section_has_students')]);
        }
        $section->delete();

        return $this->ok(__('seats.section_removed'));
    }
}
