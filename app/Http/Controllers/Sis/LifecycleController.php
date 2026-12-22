<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Sis\Lifecycle;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Runs one lifecycle step for a student from the student page (SIS-14). Called from the LifecycleTab slot. */
class LifecycleController extends Controller
{
    /** Steps that need sis_students.lifecycle. The others need sis_students.edit. */
    private const LIFECYCLE_ONLY = ['transfer', 'withdraw', 'graduate'];

    public function store(Request $request)
    {
        $student = Student::findOrFail($request->route('student'));

        $permission = in_array($request->input('type'), self::LIFECYCLE_ONLY, true) ? 'sis_students.lifecycle' : 'sis_students.edit';
        $this->must($permission);

        $t = Tenant::id();
        $data = $request->validate([
            'type' => ['required', 'string', 'in:promote,retain,transfer,withdraw,graduate,archive,reactivate'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'required_if:type,transfer,withdraw,graduate', 'string', 'max:300'],
            'leaving_letter' => ['nullable', 'boolean'],
            'contact_consent' => ['nullable', 'boolean'],
            'out_of_school' => ['nullable', 'boolean'],
            'academic_year_id' => ['nullable', 'integer', Rule::exists('sis_academic_years', 'id')->where('school_id', $t)],
            'campus_id' => ['nullable', 'integer', Rule::exists('campuses', 'id')->where('school_id', $t)],
            'grade_id' => ['nullable', 'integer', Rule::exists('grades', 'id')->where('school_id', $t)],
            'section_id' => ['nullable', 'integer', Rule::exists('sections', 'id')->where('school_id', $t)],
        ], ['reason.required_if' => __('sis_lifecycle.error_reason_required')]);

        abort_unless(SisPolicy::canSeeStudent(auth('web')->user(), $student), 404);

        try {
            Lifecycle::apply($student, $data['type'], $data, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['lifecycle' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_lifecycle.flash_done'));
    }
}
