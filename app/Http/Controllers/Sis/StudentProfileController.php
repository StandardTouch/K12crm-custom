<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\DocumentType;
use App\Models\Student;
use App\Services\Sis\CountryRules;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\StudentPortal;
use App\Services\Sis\StudentProfile;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The student master record: edit form, identity update, photo (private, signed) and approved document uploads. */
class StudentProfileController extends Controller
{
    public function edit(Request $request)
    {
        $this->must('sis_students.edit');
        $student = $this->visibleStudent($request);
        $school = Tenant::school();
        $country = strtoupper((string) ($school?->country ?: 'AE'));

        return Inertia::render('Sis/Students/Edit', [
            'student' => [
                'id' => $student->id,
                'name' => $student->fullName(),
                'studentNo' => $student->student_no,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'first_name_ar' => $student->first_name_ar,
                'last_name_ar' => $student->last_name_ar,
                'preferred_name' => $student->preferred_name,
                'date_of_birth' => $student->date_of_birth?->toDateString(),
                'gender' => $student->gender,
                'nationality' => $student->nationality,
                'id_type' => $student->id_type,
                'idMasked' => $student->national_id ? '…'.substr($student->national_id, -4) : null,
                'legacy_ids' => implode("\n", $student->legacy_ids ?? []),
                'previous_school' => $student->previous_school,
                'custom' => (object) ($student->custom ?? []),
                'photoUrl' => StudentProfile::photoUrl($student),
            ],
            'country' => $country,
            'idTypes' => CountryRules::idTypes($country),
            'customFields' => StudentProfile::customFields($school),
            'documentTypes' => DocumentType::orderBy('name')->get(['id', 'name']),
            'portal' => self::portalState($student, $school),
        ]);
    }

    /** Student portal login state for the profile: whether a login exists, is on, and whether the grade allows one. */
    private static function portalState(Student $student, ?\App\Models\School $school): array
    {
        $account = \App\Models\Sis\StudentAccount::where('student_id', $student->id)->first();

        return [
            'exists' => (bool) $account,
            'enabled' => (bool) $account?->enabled,
            'username' => $account?->username,
            'lastLoginAt' => $account?->last_login_at?->format('Y-m-d H:i'),
            'eligible' => StudentPortal::eligible($student),
            'minGradeSort' => StudentPortal::minGradeSort($school),
        ];
    }

    public function update(Request $request)
    {
        $this->must('sis_students.edit');
        $student = $this->visibleStudent($request);
        $school = Tenant::school();
        $country = strtoupper((string) ($school?->country ?: 'AE'));

        $rules = [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'first_name_ar' => ['nullable', 'string', 'max:80'],
            'last_name_ar' => ['nullable', 'string', 'max:80'],
            'preferred_name' => ['nullable', 'string', 'max:80'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender' => ['nullable', 'string', 'max:10'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'id_type' => ['nullable', Rule::in(CountryRules::idTypes($country))],
            'national_id' => ['nullable', 'string', 'max:30'],
            'legacy_ids' => ['nullable', 'string', 'max:1000'],
            'previous_school' => ['nullable', 'string', 'max:150'],
            'custom' => ['nullable', 'array'],
        ];
        $customs = StudentProfile::customFields($school);
        foreach ($customs as $field) {
            $key = 'custom.'.$field['key'];
            $rules[$key] = match ($field['type']) {
                'date' => ['nullable', 'date'],
                'select' => ['nullable', Rule::in($field['options'])],
                default => ['nullable', 'string', 'max:255'],
            };
        }
        $data = $request->validate($rules);
        $data['legacy_ids'] = preg_split('/[\r\n,]+/', (string) ($data['legacy_ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $data['custom'] = $data['custom'] ?? [];

        try {
            StudentProfile::update($student, $data, $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withInput()->withErrors(['national_id' => $e->getMessage()]);
        }

        return redirect($this->showUrl($request, $student))->with('success', __('sis_students.flash_profile_saved'));
    }

    /** Photo file: needs a valid short-lived link and a login that may open this student. */
    public function photo(Request $request)
    {
        $this->must('sis_students.view');
        $student = $this->visibleStudent($request);
        abort_unless($student->photo_path, 404);
        abort_unless(StudentProfile::photoLinkValid($student, $request->query('e'), $request->query('s')), 403);

        return Storage::disk('local')->response($student->photo_path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    public function uploadPhoto(Request $request)
    {
        $this->must('sis_students.edit');
        $student = $this->visibleStudent($request);
        $request->validate(['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);

        StudentProfile::setPhoto($student, $request->file('photo'), $request->user('web'));

        return back()->with('success', __('sis_students.flash_photo_saved'));
    }

    public function storeDocument(Request $request)
    {
        $this->must('sis_students.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'document_type_id' => ['required', Rule::exists('document_types', 'id')->where('school_id', Tenant::id())],
        ]);

        try {
            StudentProfile::storeApprovedDocument($student, $request->file('document'), (int) $data['document_type_id'], $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_students.flash_document_saved'));
    }

    /** Loads the student for this request and applies the record-level check. 404 when the viewer may not see it. */
    private function visibleStudent(Request $request): Student
    {
        $student = Student::findOrFail($request->route('student'));
        if (! SisPolicy::canSeeStudent($request->user('web'), $student)) {
            abort(404);
        }

        return $student;
    }

    private function showUrl(Request $request, Student $student): string
    {
        return route('sis.students.show', $student->id, false);
    }
}
