<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\BehaviourRecord;
use App\Models\Sis\SafeguardingCase;
use App\Models\Sis\SupportPlanAccess;
use App\Models\Student;
use App\Models\User;
use App\Services\Sis\Clinic;
use App\Services\Sis\Safeguarding;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\Wellbeing;
use App\Services\Sis\WellbeingViews;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Wellbeing (SIS-26 to SIS-29). One page with sub-tabs. Each sub-tab needs its own permission, and the
 * support plan shows only accommodations to people who are not named specialists.
 */
class WellbeingController extends Controller
{
    private const TABS = ['behaviour', 'support', 'safeguarding', 'clinic'];

    /** Each care role lands on its own tab. */
    private function defaultTab(User $user, array $tabs): string
    {
        foreach (['safeguarding', 'clinic', 'support', 'behaviour'] as $t) {
            if (in_array($t, $tabs, true) && ($t !== 'support' || $user->can('sis_support.view'))) {
                return $t;
            }
        }

        return $tabs[0];
    }

    public function index(Request $request)
    {
        $this->mustAny(['sis_behaviour.view', 'sis_support.view', 'sis_students.view', 'sis_safeguarding.view', 'sis_clinic.view']);
        $user = $request->user('web');
        $tabs = array_values(array_filter(self::TABS, fn (string $t) => $this->tabAllowed($user, $t)));
        abort_if($tabs === [], 403);
        $tab = in_array($request->query('tab'), $tabs, true) ? $request->query('tab') : $this->defaultTab($user, $tabs);

        $q = trim((string) $request->query('q', ''));
        $students = SisPolicy::scopeStudents(Student::query(), $user)
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")->orWhere('student_no', 'like', "%{$q}%")))
            ->orderBy('first_name')->limit(30)->get(['id', 'first_name', 'last_name', 'student_no'])
            ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->fullName(), 'studentNo' => $s->student_no]);

        $student = null;
        $data = null;
        if ($request->query('student')) {
            $student = Student::findOrFail($request->query('student'));
            abort_unless(SisPolicy::canSeeStudent($user, $student), 404);
            $data = $this->tabData($user, $tab, $student);
        }

        return Inertia::render('Sis/Wellbeing/Index', [
            'tabs' => collect($tabs)->map(fn (string $t) => ['key' => $t, 'label' => __('sis_wellbeing.tab_'.$t)])->values(),
            'tab' => $tab,
            'q' => $q,
            'students' => $students,
            'student' => $student ? ['id' => $student->id, 'name' => $student->fullName(), 'studentNo' => $student->student_no] : null,
            'data' => $data,
            'options' => [
                'kinds' => Wellbeing::KINDS, 'channels' => Wellbeing::CHANNELS, 'categories' => Safeguarding::CATEGORIES,
                'entryKinds' => Safeguarding::ENTRY_KINDS,
            ],
        ]);
    }

    public function storeBehaviour(Request $request)
    {
        $this->must('sis_behaviour.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(Wellbeing::KINDS)],
            'occurred_on' => ['required', 'date'],
            'points' => ['nullable', 'integer', 'between:-10,10'],
            'description' => ['required', 'string', 'max:3000'],
            'actions' => ['nullable', 'string', 'max:3000'],
            'family_contacted' => ['boolean'],
            'contact_channel' => ['nullable', Rule::in(Wellbeing::CHANNELS)],
            'send_message' => ['boolean'],
        ]);
        Wellbeing::addBehaviour($student, $data, $request->user('web'));

        return back()->with('success', __('sis_wellbeing.flash_behaviour_saved'));
    }

    public function voidBehaviour(Request $request)
    {
        $this->must('sis_behaviour.edit');
        $record = BehaviourRecord::findOrFail($request->route('record'));
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), Student::findOrFail($record->student_id)), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);
        try {
            Wellbeing::voidBehaviour($record, $data['reason'], $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_wellbeing.flash_voided'));
    }

    public function saveSupport(Request $request)
    {
        $this->must('sis_support.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'needs' => ['nullable', 'string', 'max:5000'],
            'accommodations' => ['nullable', 'string', 'max:5000'],
            'goals' => ['nullable', 'string', 'max:5000'],
            'schedule' => ['nullable', 'string', 'max:2000'],
            'review_on' => ['nullable', 'date'],
            'outcomes' => ['nullable', 'string', 'max:5000'],
        ]);
        // Goals are typed one per line and stored as a list.
        $data['goals'] = collect(preg_split('/\r\n|\r|\n/', (string) ($data['goals'] ?? '')))->map(fn ($g) => trim($g))->filter()
            ->map(fn (string $g) => ['goal' => $g])->values()->all();
        Wellbeing::saveSupportPlan($student, $data, $request->user('web'));

        return back()->with('success', __('sis_wellbeing.flash_support_saved'));
    }

    public function grantSupport(Request $request)
    {
        $this->must('sis_support.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate(['user_id' => ['required', Rule::exists('school_user', 'user_id')->where('school_id', Tenant::id())->where('active', true)]]);
        try {
            Wellbeing::grantSupportAccess($student, (int) $data['user_id'], $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['user_id' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_wellbeing.flash_access_granted'));
    }

    public function revokeSupport(Request $request)
    {
        $this->must('sis_support.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        Wellbeing::revokeSupportAccess($student, (int) $data['user_id'], $request->user('web'));

        return back()->with('success', __('sis_wellbeing.flash_access_revoked'));
    }

    public function openCase(Request $request)
    {
        $this->must('sis_safeguarding.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'category' => ['required', Rule::in(Safeguarding::CATEGORIES)],
            'summary' => ['nullable', 'string', 'max:5000'],
            'lead_user_id' => ['nullable', Rule::exists('school_user', 'user_id')->where('school_id', Tenant::id())->where('active', true)],
        ]);
        Safeguarding::openCase($student, $data, $request->user('web'));

        return back()->with('success', __('sis_wellbeing.flash_case_opened'));
    }

    public function caseEntry(Request $request)
    {
        $this->must('sis_safeguarding.edit');
        $case = $this->visibleCase($request);
        $data = $request->validate([
            'kind' => ['required', Rule::in(Safeguarding::ENTRY_KINDS)],
            'occurred_at' => ['required', 'date'],
            'body' => ['required', 'string', 'max:5000'],
            'review_on' => ['nullable', 'date'],
        ]);
        Safeguarding::addEntry($case, $data, $request->user('web'));

        return back()->with('success', __('sis_wellbeing.flash_entry_added'));
    }

    public function caseStatus(Request $request)
    {
        $this->must('sis_safeguarding.edit');
        $case = $this->visibleCase($request);
        $data = $request->validate(['status' => ['required', Rule::in(['open', 'closed'])]]);
        Safeguarding::setStatus($case, $data['status'], $request->user('web'));

        return back()->with('success', __('sis_wellbeing.flash_status_saved'));
    }

    /** Full export of a case as a JSON file. Needs sis_safeguarding.edit and a reason, and is audited. */
    public function caseExport(Request $request)
    {
        $this->must('sis_safeguarding.edit');
        $case = $this->visibleCase($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        try {
            $export = Safeguarding::export($case, $data['reason'], $request->user('web'));
        } catch (SisRuleException $e) {
            return back()->withErrors(['reason' => $e->getMessage()]);
        }

        return response()->streamDownload(
            fn () => print json_encode($export, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
            'safeguarding-'.$case->ref_no.'.json',
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']
        );
    }

    public function clinicVisit(Request $request)
    {
        $this->must('sis_clinic.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'visited_at' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:200'],
            'treatment' => ['nullable', 'string', 'max:2000'],
            'medication_given' => ['nullable', 'string', 'max:200'],
            'sent_home' => ['boolean'],
        ]);
        Clinic::addVisit($student, $data, $request->user('web'));

        return back()->with('success', __('sis_wellbeing.flash_visit_saved'));
    }

    public function clinicMedication(Request $request)
    {
        $this->must('sis_clinic.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'guardian_id' => ['nullable', Rule::exists('guardians', 'id')->where('family_id', $student->family_id)],
            'medication' => ['required', 'string', 'max:200'],
            'dose' => ['nullable', 'string', 'max:100'],
            'signed_on' => ['required', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:signed_on'],
        ]);
        Clinic::addMedication($student, $data, $request->user('web'));

        return back()->with('success', __('sis_wellbeing.flash_medication_saved'));
    }

    public function clinicImmunization(Request $request)
    {
        $this->must('sis_clinic.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate([
            'vaccine' => ['required', 'string', 'max:100'],
            'given_on' => ['nullable', 'date'],
            'expires_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:200'],
        ]);
        Clinic::addImmunization($student, $data, $request->user('web'));

        return back()->with('success', __('sis_wellbeing.flash_immunization_saved'));
    }

    private function tabAllowed(User $user, string $tab): bool
    {
        return match ($tab) {
            'behaviour' => (bool) $user->can('sis_behaviour.view'),
            'support' => (bool) ($user->can('sis_support.view') || $user->can('sis_students.view')),
            'safeguarding' => Safeguarding::canView($user),
            'clinic' => (bool) $user->can('sis_clinic.view'),
            default => false,
        };
    }

    /** @return array<string, mixed>|null */
    private function tabData(User $user, string $tab, Student $student): ?array
    {
        return match ($tab) {
            'behaviour' => WellbeingViews::behaviour($user, $student),
            'support' => WellbeingViews::support($user, $student),
            'safeguarding' => WellbeingViews::safeguarding($user, $student),
            'clinic' => WellbeingViews::clinic($user, $student),
            default => null,
        };
    }

    private function visibleStudent(Request $request): Student
    {
        $student = Student::findOrFail($request->input('student_id'));
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), $student), 404);

        return $student;
    }

    private function visibleCase(Request $request): SafeguardingCase
    {
        $case = SafeguardingCase::findOrFail($request->route('case'));
        abort_unless(Safeguarding::canView($request->user('web')), 404);
        abort_unless(SisPolicy::canSeeStudent($request->user('web'), Student::findOrFail($case->student_id)), 404);

        return $case;
    }
}
