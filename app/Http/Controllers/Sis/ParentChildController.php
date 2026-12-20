<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Sis\Slots\Slots;
use App\Services\Sis\SisPolicy;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** One child on the parent portal: sibling switcher and the ParentSections slots this guardian may see. */
class ParentChildController extends Controller
{
    public function show(Request $request)
    {
        $guardian = $request->user('parent');
        $student = Student::with('family:id,name')->findOrFail($request->route('student'));
        abort_unless(SisPolicy::canSeeStudent($guardian, $student), 404);

        $placement = $student->placements()->with('section.grade:id,name')->onDate(now()->toDateString())->first();
        $siblings = $guardian->visibleStudents()->reject(fn (Student $s) => $s->id === $student->id)->values()
            ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->fullName()]);

        $sections = Slots::for(Slots::PARENT_SECTIONS, $guardian, $student);

        return Inertia::render('Sis/Parent/Child', [
            'schoolName' => \App\Support\Tenant::school()?->name,
            'student' => [
                'id' => $student->id,
                'name' => $student->fullName(),
                'dob' => $student->date_of_birth?->format('d M Y'),
                'section' => $placement?->section?->name,
                'grade' => $placement?->section?->grade?->name,
                'studentNo' => $student->student_no,
            ],
            'siblings' => $siblings,
            'sections' => collect($sections)->map(fn ($s) => [
                'key' => $s->key(),
                'component' => class_basename($s),
                'data' => $s->props($guardian, $student),
            ])->values(),
        ]);
    }
}
