<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Sis\EscalationContact;
use App\Models\Sis\MedicalAlert;
use App\Models\Sis\PickupPerson;
use App\Models\Sis\StudentGuardian;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Safety;
use App\Services\Sis\SisPolicy;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Safety page (SIS-16): find a student, see alerts, pickup people and the restricted incident log, and record new ones. */
class SafetyController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_safety.view');
        $user = $request->user('web');
        $q = trim((string) $request->query('q', ''));

        $students = SisPolicy::scopeStudents(Student::query(), $user)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")->orWhere('student_no', 'like', "%{$q}%")))
            ->orderBy('first_name')->limit(30)->get(['id', 'first_name', 'last_name', 'student_no'])
            ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->fullName(), 'studentNo' => $s->student_no]);

        $detail = null;
        if ($request->query('student')) {
            $student = Student::findOrFail($request->query('student'));
            abort_unless(SisPolicy::canSeeStudent($user, $student), 404);
            $detail = self::detail($user, $student);
        }

        return Inertia::render('Sis/Safety/Index', [
            'q' => $q,
            'students' => $students,
            'detail' => $detail,
            'contacts' => Safety::contacts()->map(fn (EscalationContact $c) => [
                'id' => $c->id, 'type' => $c->type, 'name' => $c->name, 'phone' => $c->phone,
                'campus' => $c->campus?->name, 'user' => $c->user?->name,
            ])->values(),
            'campuses' => Campus::orderBy('name')->get(['id', 'name']),
            'users' => User::whereIn('id', Tenant::school()->users()->select('users.id'))->orderBy('name')->limit(300)->get(['id', 'name']),
            'severities' => Safety::SEVERITIES,
            'visibleTo' => Safety::VISIBLE_TO,
            'incidentTypes' => Safety::INCIDENT_TYPES,
            'contactTypes' => Safety::CONTACT_TYPES,
            'canEdit' => (bool) $user->can('sis_safety.edit'),
            'canReportIncident' => (bool) ($user->can('sis_safety.edit') || $user->can('sis_safeguarding.edit')),
        ]);
    }

    /** @return array<string, mixed> */
    public static function detail(User $user, Student $student): array
    {
        $guardianPickups = StudentGuardian::with('guardian:id,name,phone')->where('student_id', $student->id)->where('can_pickup', true)->get()
            ->map(fn (StudentGuardian $l) => ['id' => $l->guardian?->id, 'name' => $l->guardian?->name, 'relationship' => $l->relationship, 'phone' => $l->guardian?->phone])
            ->values();

        return [
            'student' => ['id' => $student->id, 'name' => $student->fullName(), 'studentNo' => $student->student_no],
            'alerts' => Safety::alertsFor($user, $student)->map(fn (MedicalAlert $a) => [
                'id' => $a->id, 'severity' => $a->severity, 'condition' => $a->condition, 'medication' => $a->medication,
                'instructionsEn' => $a->instructions_en, 'instructionsAr' => $a->instructions_ar, 'visibleTo' => $a->visible_to,
            ])->values(),
            'pickup' => Safety::pickupPeopleFor($student)->values(),
            'guardianPickups' => $guardianPickups,
            'incidents' => Safety::canSeeIncidents($user) ? Safety::incidentsFor($user, $student)->map(fn ($i) => [
                'id' => $i->id, 'occurredAt' => $i->occurred_at?->format('Y-m-d H:i'), 'type' => $i->type, 'description' => $i->description,
                'actions' => $i->actions, 'restricted' => (bool) $i->restricted, 'reportedBy' => $i->reporter?->name,
            ])->values() : null,
        ];
    }

    public function storeAlert(Request $request)
    {
        $this->must('sis_safety.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'severity' => ['required', Rule::in(Safety::SEVERITIES)],
            'condition' => ['required', 'string', 'max:200'],
            'instructions_en' => ['nullable', 'string', 'max:2000'],
            'instructions_ar' => ['nullable', 'string', 'max:2000'],
            'medication' => ['nullable', 'string', 'max:200'],
            'visible_to' => ['required', Rule::in(Safety::VISIBLE_TO)],
        ]);
        Safety::addAlert($student, $data, $request->user('web'));

        return back()->with('success', __('sis_safety.flash_alert_added'));
    }

    public function resolveAlert(Request $request)
    {
        $this->must('sis_safety.edit');
        $alert = MedicalAlert::findOrFail($request->route('alert'));
        $this->visibleStudentById($request, $alert->student_id);
        Safety::resolveAlert($alert, $request->user('web'));

        return back()->with('success', __('sis_safety.flash_alert_resolved'));
    }

    public function storePickup(Request $request)
    {
        $this->must('sis_safety.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'relation' => ['nullable', 'string', 'max:40'],
            'id_number' => ['nullable', 'string', 'max:40'],
            'phone' => ['nullable', 'string', 'max:30'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
        ]);
        Safety::addPickupPerson($student, $data, $request->user('web'));

        return back()->with('success', __('sis_safety.flash_pickup_added'));
    }

    public function deactivatePickup(Request $request)
    {
        $this->must('sis_safety.edit');
        $person = PickupPerson::findOrFail($request->route('person'));
        $this->visibleStudentById($request, $person->student_id);
        Safety::deactivatePickupPerson($person, $request->user('web'));

        return back()->with('success', __('sis_safety.flash_pickup_removed'));
    }

    public function storeContact(Request $request)
    {
        $this->must('sis_safety.edit');
        $data = $request->validate([
            'type' => ['required', Rule::in(Safety::CONTACT_TYPES)],
            'campus_id' => ['nullable', Rule::exists('campuses', 'id')->where('school_id', Tenant::id())],
            'user_id' => ['nullable', Rule::exists('school_user', 'user_id')->where('school_id', Tenant::id())->where('active', true)],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);
        EscalationContact::create($data + ['school_id' => Tenant::id()]);

        return back()->with('success', __('sis_safety.flash_contact_added'));
    }

    public function storeIncident(Request $request)
    {
        $this->mustAny(['sis_safety.edit', 'sis_safeguarding.edit']);
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'occurred_at' => ['required', 'date'],
            'type' => ['required', Rule::in(Safety::INCIDENT_TYPES)],
            'description' => ['required', 'string', 'max:5000'],
            'actions' => ['nullable', 'string', 'max:5000'],
            'restricted' => ['boolean'],
            'escalated_to' => ['nullable', Rule::exists('school_user', 'user_id')->where('school_id', Tenant::id())->where('active', true)],
        ]);
        Safety::addIncident($student, $data, $request->user('web'));

        return back()->with('success', __('sis_safety.flash_incident_added'));
    }

    private function visibleStudent(Request $request): Student
    {
        return $this->visibleStudentById($request, $request->input('student_id'));
    }

    private function visibleStudentById(Request $request, mixed $id): Student
    {
        $student = Student::findOrFail($id);
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), $student), 404);

        return $student;
    }
}
