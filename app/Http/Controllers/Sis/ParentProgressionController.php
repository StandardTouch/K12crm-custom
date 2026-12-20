<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\Sis\Course;
use App\Models\Sis\SubjectWindow;
use App\Models\Student;
use App\Services\Sis\Progression;
use App\Services\Sis\SisPolicy;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** Parent subject choice for one child, inside an open window the parent may use. */
class ParentProgressionController extends Controller
{
    public function choose(Request $request)
    {
        $guardian = auth('parent')->user();
        if (! $guardian instanceof Guardian) {
            throw new NotFoundHttpException;
        }
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'window_id' => ['required', 'integer'],
            'course_id' => ['required', 'integer'],
        ]);
        $student = Student::findOrFail($data['student_id']);
        if (! SisPolicy::canSeeStudent($guardian, $student)) {
            throw new NotFoundHttpException;
        }
        Progression::choose(SubjectWindow::findOrFail($data['window_id']), $student, Course::findOrFail($data['course_id']), ['guardian' => $guardian]);

        return back()->with('success', __('sis_progression.choice_saved'));
    }
}
