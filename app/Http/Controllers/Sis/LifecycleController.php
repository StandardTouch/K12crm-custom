<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Sis\Lifecycle;
use App\Services\Sis\SisRuleException;
use Illuminate\Http\Request;

/** Runs one lifecycle step for a student from the student page (SIS-14). Called from the LifecycleTab slot. */
class LifecycleController extends Controller
{
    /** Steps that need sis_students.lifecycle. The others need sis_students.edit. */
    private const LIFECYCLE_ONLY = ['transfer', 'withdraw', 'graduate'];

    public function store(Request $request)
    {
        $student = Student::findOrFail($request->route('student'));

        $data = $request->validate([
            'type' => ['required', 'string', 'in:promote,retain,transfer,withdraw,graduate,archive,reactivate'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:300'],
            'leaving_letter' => ['nullable', 'boolean'],
            'contact_consent' => ['nullable', 'boolean'],
            'out_of_school' => ['nullable', 'boolean'],
            'academic_year_id' => ['nullable', 'integer'],
            'campus_id' => ['nullable', 'integer'],
            'grade_id' => ['nullable', 'integer'],
            'section_id' => ['nullable', 'integer'],
        ]);

        $permission = in_array($data['type'], self::LIFECYCLE_ONLY, true) ? 'sis_students.lifecycle' : 'sis_students.edit';
        $this->must($permission);

        try {
            Lifecycle::apply($student, $data['type'], $data, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['lifecycle' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_lifecycle.flash_done'));
    }
}
