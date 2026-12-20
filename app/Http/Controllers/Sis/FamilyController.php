<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Services\Sis\Families;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Guardians per child, contact channel, and the shared-contact duplicate review (SIS-03). */
class FamilyController extends Controller
{
    public function duplicates()
    {
        $this->must('sis_families.view');

        return Inertia::render('Sis/Families/Duplicates', [
            'pairs' => Families::duplicateCandidates(),
            'canEdit' => (bool) auth('web')->user()?->can('sis_families.edit'),
        ]);
    }

    public function same(Request $request)
    {
        $this->must('sis_families.edit');
        $data = $request->validate([
            'guardian_id' => ['required', Rule::exists('guardians', 'id')->where('school_id', Tenant::id())],
            'other_guardian_id' => ['required', 'different:guardian_id', Rule::exists('guardians', 'id')->where('school_id', Tenant::id())],
            'student_id' => ['required', Rule::exists('students', 'id')->where('school_id', Tenant::id())],
        ]);

        try {
            Families::markSamePerson(Guardian::findOrFail($data['guardian_id']), Guardian::findOrFail($data['other_guardian_id']),
                Student::findOrFail($data['student_id']), $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['student_id' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.flash_linked'));
    }

    public function different(Request $request)
    {
        $this->must('sis_families.edit');
        $data = $request->validate([
            'guardian_id' => ['required', Rule::exists('guardians', 'id')->where('school_id', Tenant::id())],
            'other_guardian_id' => ['required', 'different:guardian_id', Rule::exists('guardians', 'id')->where('school_id', Tenant::id())],
        ]);
        Families::markDifferent(Guardian::findOrFail($data['guardian_id']), Guardian::findOrFail($data['other_guardian_id']), $request->user('web'));

        return back()->with('success', __('sis_families.flash_different'));
    }

    public function addGuardian(Request $request)
    {
        $this->must('sis_families.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['existing', 'new'])],
            'guardian_id' => ['nullable', 'required_if:mode,existing', Rule::exists('guardians', 'id')->where('school_id', Tenant::id())],
            'name' => ['nullable', 'required_if:mode,new', 'string', 'max:120'],
            'relationship' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
        ]);

        try {
            Families::addGuardian($student, $data, $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['mode' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.flash_guardian_added'));
    }

    public function rights(Request $request)
    {
        $this->must('sis_families.edit');
        $student = $this->visibleStudent($request);
        $guardian = Guardian::findOrFail($request->route('guardian'));
        $linked = StudentGuardian::where('student_id', $student->id)->where('guardian_id', $guardian->id)->exists();
        abort_unless($linked || $guardian->family_id === $student->family_id, 404);

        $data = $request->validate([
            'relationship' => ['nullable', 'string', 'max:30'],
            'can_view' => ['boolean'],
            'can_pickup' => ['boolean'],
            'is_emergency' => ['boolean'],
            'receives_reports' => ['boolean'],
            'restricted' => ['boolean'],
            'restricted_reason' => ['nullable', 'string', 'max:200'],
            'priority' => ['required', 'integer', 'min:1', 'max:9'],
        ]);

        try {
            Families::setRights($student, $guardian, $data, $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['restricted_reason' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.flash_rights_saved'));
    }

    public function channel(Request $request)
    {
        $this->must('sis_families.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate(['preferred_channel' => ['required', Rule::in(['whatsapp', 'sms', 'email'])]]);

        try {
            Families::setChannel(Family::findOrFail($student->family_id), $data['preferred_channel'], $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['preferred_channel' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_families.flash_channel_saved'));
    }

    private function visibleStudent(Request $request): Student
    {
        $student = Student::findOrFail($request->route('student'));
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), $student), 404);

        return $student;
    }
}
