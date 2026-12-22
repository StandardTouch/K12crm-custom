<?php

namespace App\Http\Controllers;

use App\Models\ApplicationForm;
use App\Services\Ai;
use App\Support\Access;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Form builder. One form per audience (parent, admissions officer, academic reviewer,
 * finance officer...). Schema is JSON: steps, fields, required, skip, conditions.
 */
class FormController extends Controller
{
    public const AUDIENCES = [
        'parent' => 'Parent application',
        'admissions_officer' => 'Admissions officer intake',
        'academic_reviewer' => 'Academic reviewer scorecard',
        'finance_officer' => 'Finance officer checks',
        'principal' => 'Principal decision note',
        'support_agent' => 'Support ticket',
    ];

    public const FIELD_TYPES = ['text', 'textarea', 'number', 'date', 'select', 'phone', 'email', 'file', 'checkbox', 'radio', 'country'];

    /** The questions every referee is asked, for this school. Editing needs forms.edit. */
    public function saveReferenceQuestions(Request $request)
    {
        $this->must('forms.edit');
        $data = $request->validate([
            'questions' => 'required|array|min:1|max:10',
            'questions.*.en' => 'required|string|max:300',
            'questions.*.ar' => 'nullable|string|max:300',
        ]);
        \App\Services\References::saveQuestions($data['questions']);

        return back()->with('success', 'Reference questions saved. New reference requests will use them.');
    }

    public function index()
    {
        $this->must('forms.view');

        return Inertia::render('Forms/Index', [
            'forms' => ApplicationForm::orderBy('audience')->orderBy('name')->get()->map(fn ($f) => [
                'id' => $f->id, 'name' => $f->name, 'audience' => $f->audience,
                'audience_label' => self::AUDIENCES[$f->audience] ?? $f->audience, 'status' => $f->status, 'version' => $f->version,
                'steps' => count($f->schema['steps'] ?? []),
            ]),
            'audiences' => self::AUDIENCES,
            'canEdit' => (bool) auth()->user()?->can('forms.edit'),
            'referenceQuestions' => \App\Services\References::questions(),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('forms.edit');
        $data = $request->validate([
            'audience' => 'required|in:'.implode(',', array_keys(self::AUDIENCES)),
            'name' => 'required|string|max:120',
            'from' => 'nullable|in:blank,template,ai',
            'request' => 'nullable|string|max:300',
        ]);
        abort_if(($data['from'] ?? null) === 'ai' && ! Ai::enabled(), 403, __('settings.ai_off'));

        $schema = match ($data['from'] ?? 'blank') {
            'template' => self::templateFor($data['audience']),
            'ai' => Ai::draftForm($data['request'] ?? $data['name'], $data['audience']),
            default => ['steps' => [['id' => 'step_1', 'title' => 'Step 1', 'fields' => []]]],
        };

        $form = ApplicationForm::create([
            'name' => $data['name'],
            'audience' => $data['audience'],
            'status' => 'draft',
            'version' => 1,
            'schema' => $schema,
        ]);

        return redirect('/forms/'.$form->id)->with('success', 'Form created. Add fields, then publish.');
    }

    public function show(ApplicationForm $form)
    {
        $this->must('forms.view');

        return Inertia::render('Forms/Builder', [
            'form' => [
                'id' => $form->id, 'name' => $form->name, 'audience' => $form->audience,
                'audience_label' => self::AUDIENCES[$form->audience] ?? $form->audience,
                'status' => $form->status, 'version' => $form->version, 'schema' => $form->schema,
            ],
            'fieldTypes' => self::FIELD_TYPES,
            'canEdit' => (bool) auth()->user()?->can('forms.edit'),
            'canPublish' => (bool) auth()->user()?->can('forms.publish'),
            'audiences' => self::AUDIENCES,
        ]);
    }

    public function update(Request $request, ApplicationForm $form)
    {
        $this->must('forms.edit');
        $data = $request->validate(['schema' => 'required|array', 'name' => 'nullable|string|max:120']);
        $this->validateSchema($data['schema']);

        $form->update([
            'schema' => $data['schema'],
            'name' => $data['name'] ?? $form->name,
            'status' => 'draft',
        ]);

        return back()->with('success', 'Draft saved.');
    }

    public function publish(ApplicationForm $form)
    {
        $this->must('forms.publish');
        $steps = $form->schema['steps'] ?? [];
        if (empty($steps) || collect($steps)->sum(fn ($s) => count($s['fields'] ?? [])) === 0) {
            return back()->withErrors(['schema' => 'Add at least one field before publishing.']);
        }

        if ($form->audience === 'parent') {
            ApplicationForm::where('audience', 'parent')->where('status', 'published')->update(['status' => 'archived']);
        }
        $form->update(['status' => 'published', 'version' => $form->version + 1]);

        return back()->with('success', 'Published as version '.$form->version.'.');
    }

    public function duplicate(ApplicationForm $form)
    {
        $this->must('forms.edit');
        $copy = $form->replicate(['status']);
        $copy->name = $form->name.' (copy)';
        $copy->status = 'draft';
        $copy->version = 1;
        $copy->save();

        return redirect('/forms/'.$copy->id);
    }

    /** Dry run for the builder preview. */
    public function previewCheck(Request $request)
    {
        $data = $request->validate(['schema' => 'required|array']);
        $this->validateSchema($data['schema']);

        return response()->json(['ok' => true]);
    }

    private function validateSchema(array $schema): void
    {
        foreach ($schema['steps'] ?? [] as $step) {
            foreach ($step['fields'] ?? [] as $field) {
                validator($field, [
                    'key' => ['required', 'alpha_dash', 'max:60'],
                    'label' => ['required', 'string', 'max:160'],
                    'type' => ['required', 'in:'.implode(',', self::FIELD_TYPES)],
                ])->validate();
            }
        }
    }

    public static function templateFor(string $audience): array
    {
        $country = \App\Support\Tenant::school()?->country;

        return match ($audience) {
            'parent' => ['steps' => [
                ['id' => 'student', 'title' => 'Student', 'fields' => [
                    ['key' => 'student_first_name', 'label' => 'First name', 'type' => 'text', 'required' => true],
                    ['key' => 'student_last_name', 'label' => 'Last name', 'type' => 'text', 'required' => true],
                    ['key' => 'date_of_birth', 'label' => 'Date of birth', 'type' => 'date', 'required' => true],
                    ['key' => 'nationality', 'label' => __('country_pack.template.nationality'), 'type' => 'country', 'required' => true],
                ]],
                ['id' => 'ids', 'title' => 'Identity', 'optional' => true, 'fields' => [
                    ['key' => 'national_id', 'label' => \App\Support\Countries::idFieldLabel($country), 'type' => 'text', 'required' => false, 'sensitive' => true],
                    ['key' => 'passport_no', 'label' => 'Passport number', 'type' => 'text', 'required' => false, 'sensitive' => true],
                ]],
                ['id' => 'guardian', 'title' => __('country_pack.template.guardian_step'), 'fields' => [
                    ['key' => 'guardian_name', 'label' => __('country_pack.template.guardian_name'), 'type' => 'text', 'required' => true],
                    ['key' => 'guardian_relationship', 'label' => __('country_pack.template.relationship'), 'type' => 'select', 'required' => true,
                        'options' => [__('country_pack.template.father'), __('country_pack.template.mother'), __('country_pack.template.other_guardian')]],
                    ['key' => 'guardian_phone', 'label' => __('country_pack.template.guardian_phone'), 'type' => 'phone', 'required' => true],
                    ['key' => 'guardian_email', 'label' => __('country_pack.template.guardian_email'), 'type' => 'email', 'required' => false],
                ]],
                ['id' => 'school', 'title' => 'School history', 'optional' => true, 'fields' => [
                    ['key' => 'previous_school', 'label' => 'Previous school', 'type' => 'text', 'required' => false],
                    ['key' => 'has_sibling', 'label' => 'Does the child have a sibling at this school?', 'type' => 'radio', 'required' => false, 'options' => ['Yes', 'No']],
                    ['key' => 'sibling_name', 'label' => 'Sibling name', 'type' => 'text', 'required' => false, 'condition' => ['key' => 'has_sibling', 'equals' => 'Yes']],
                ]],
                ['id' => 'declaration', 'title' => __('country_pack.template.declaration_step'), 'fields' => [
                    ['key' => 'declaration', 'label' => __('country_pack.template.declaration'), 'type' => 'checkbox', 'required' => true],
                ]],
            ]],
            'academic_reviewer' => ['steps' => [
                ['id' => 'scores', 'title' => 'Scorecard', 'fields' => [
                    ['key' => 'academic', 'label' => 'Academic readiness (0–10)', 'type' => 'number', 'required' => true],
                    ['key' => 'readiness', 'label' => 'Learning readiness (0–10)', 'type' => 'number', 'required' => true],
                    ['key' => 'fit', 'label' => 'Fit with school values (0–10)', 'type' => 'number', 'required' => true],
                ]],
            ]],
            'finance_officer' => ['steps' => [
                ['id' => 'checks', 'title' => 'Finance checks', 'fields' => [
                    ['key' => 'sibling_discount', 'label' => 'Sibling discount applies', 'type' => 'checkbox', 'required' => false],
                    ['key' => 'scholarship', 'label' => 'Scholarship or discount code', 'type' => 'text', 'required' => false],
                ]],
            ]],
            default => ['steps' => [['id' => 'step_1', 'title' => 'Details', 'fields' => [
                ['key' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'required' => false],
            ]]]],
        };
    }
}
