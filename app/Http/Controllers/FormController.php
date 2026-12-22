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

        return back()->with('success', __('ui.forms.reference_questions_saved_new_reference'));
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
            default => ['steps' => [['id' => 'step_1', 'title' => __('ui.forms.step', ['n' => 1], 'en'), 'title_ar' => __('ui.forms.step', ['n' => 1], 'ar'), 'fields' => []]]],
        };

        $form = ApplicationForm::create([
            'name' => $data['name'],
            'audience' => $data['audience'],
            'status' => 'draft',
            'version' => 1,
            'schema' => $schema,
        ]);

        return redirect('/forms/'.$form->id)->with('success', __('ui.forms.form_created_add_fields_then'));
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

        // A published or archived form starts its next version; a draft keeps its number.
        $bump = $form->status !== 'draft';
        $form->update([
            'version' => $bump ? $form->version + 1 : $form->version,
            'schema' => $data['schema'],
            'name' => $data['name'] ?? $form->name,
            'status' => 'draft',
        ]);

        return back()->with('success', __('ui.forms.draft_saved'));
    }

    public function publish(ApplicationForm $form)
    {
        $this->must('forms.publish');
        $steps = $form->schema['steps'] ?? [];
        if (empty($steps) || collect($steps)->sum(fn ($s) => count($s['fields'] ?? [])) === 0) {
            return back()->withErrors(['schema' => __('ui.forms.add_at_least_one_field')]);
        }

        if ($form->audience === 'parent') {
            ApplicationForm::where('audience', 'parent')->where('status', 'published')->update(['status' => 'archived']);
        }
        $form->update(['status' => 'published']);

        return back()->with('success', __('ui.forms.published_as_version', ['version' => $form->version]));
    }

    public function duplicate(ApplicationForm $form)
    {
        $this->must('forms.edit');
        $copy = $form->replicate(['status']);
        $copy->name = __('ui.forms.copy', ['name' => $form->name]);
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
            validator($step, ['title' => 'nullable|string|max:120', 'title_ar' => 'nullable|string|max:120'])->validate();
            foreach ($step['fields'] ?? [] as $field) {
                validator($field, [
                    'key' => ['required', 'alpha_dash', 'max:60'],
                    'label' => ['required', 'string', 'max:160'],
                    'type' => ['required', 'in:'.implode(',', self::FIELD_TYPES)],
                    'label_ar' => ['nullable', 'string', 'max:160'],
                    'options' => ['nullable', 'array', 'max:50'],
                    'options.*' => ['string', 'max:120'],
                    'options_ar' => ['nullable', 'array'],
                    'options_ar.*' => ['nullable', 'string', 'max:120'],
                ])->validate();
                // Arabic options are display text only, matched by position to the English values.
                if (count($field['options_ar'] ?? []) > count($field['options'] ?? [])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['schema' => __('ui.forms.each_field_can_have_at')]);
                }
            }
        }
    }

    public static function templateFor(string $audience): array
    {
        $country = \App\Support\Tenant::school()?->country;

        return match ($audience) {
            'parent' => ['steps' => [
                ['id' => 'student', 'title' => 'Student', 'title_ar' => 'الطالب', 'fields' => [
                    ['key' => 'student_first_name', 'label' => 'First name', 'label_ar' => 'الاسم الأول', 'type' => 'text', 'required' => true],
                    ['key' => 'student_last_name', 'label' => 'Last name', 'label_ar' => 'اسم العائلة', 'type' => 'text', 'required' => true],
                    ['key' => 'date_of_birth', 'label' => 'Date of birth', 'label_ar' => 'تاريخ الميلاد', 'type' => 'date', 'required' => true],
                    ['key' => 'nationality', 'label' => __('country_pack.template.nationality'), 'label_ar' => __('country_pack.template.nationality', [], 'ar'), 'type' => 'country', 'required' => true],
                ]],
                ['id' => 'ids', 'title' => 'Identity', 'title_ar' => 'الهوية', 'optional' => true, 'fields' => [
                    ['key' => 'national_id', 'label' => \App\Support\Countries::idFieldLabel($country), 'label_ar' => 'رقم الهوية / الإقامة', 'type' => 'text', 'required' => false, 'sensitive' => true],
                    ['key' => 'passport_no', 'label' => 'Passport number', 'label_ar' => 'رقم جواز السفر', 'type' => 'text', 'required' => false, 'sensitive' => true],
                ]],
                ['id' => 'guardian', 'title' => __('country_pack.template.guardian_step'), 'title_ar' => __('country_pack.template.guardian_step', [], 'ar'), 'fields' => [
                    ['key' => 'guardian_name', 'label' => __('country_pack.template.guardian_name'), 'label_ar' => __('country_pack.template.guardian_name', [], 'ar'), 'type' => 'text', 'required' => true],
                    ['key' => 'guardian_relationship', 'label' => __('country_pack.template.relationship'), 'label_ar' => __('country_pack.template.relationship', [], 'ar'), 'type' => 'select', 'required' => true,
                        'options' => [__('country_pack.template.father'), __('country_pack.template.mother'), __('country_pack.template.other_guardian')],
                        'options_ar' => [__('country_pack.template.father', [], 'ar'), __('country_pack.template.mother', [], 'ar'), __('country_pack.template.other_guardian', [], 'ar')]],
                    ['key' => 'guardian_phone', 'label' => __('country_pack.template.guardian_phone'), 'label_ar' => __('country_pack.template.guardian_phone', [], 'ar'), 'type' => 'phone', 'required' => true],
                    ['key' => 'guardian_email', 'label' => __('country_pack.template.guardian_email'), 'label_ar' => __('country_pack.template.guardian_email', [], 'ar'), 'type' => 'email', 'required' => false],
                ]],
                ['id' => 'school', 'title' => 'School history', 'title_ar' => 'السجل الدراسي', 'optional' => true, 'fields' => [
                    ['key' => 'previous_school', 'label' => 'Previous school', 'label_ar' => 'المدرسة السابقة', 'type' => 'text', 'required' => false],
                    ['key' => 'has_sibling', 'label' => 'Does the child have a sibling at this school?', 'label_ar' => 'هل للطفل أخ أو أخت في هذه المدرسة؟', 'type' => 'radio', 'required' => false, 'options' => ['Yes', 'No'], 'options_ar' => ['نعم', 'لا']],
                    ['key' => 'sibling_name', 'label' => 'Sibling name', 'label_ar' => 'اسم الأخ أو الأخت', 'type' => 'text', 'required' => false, 'condition' => ['key' => 'has_sibling', 'equals' => 'Yes']],
                ]],
                ['id' => 'declaration', 'title' => __('country_pack.template.declaration_step'), 'title_ar' => __('country_pack.template.declaration_step', [], 'ar'), 'fields' => [
                    ['key' => 'declaration', 'label' => __('country_pack.template.declaration'), 'label_ar' => __('country_pack.template.declaration', [], 'ar'), 'type' => 'checkbox', 'required' => true],
                ]],
            ]],
            'academic_reviewer' => ['steps' => [
                ['id' => 'scores', 'title' => 'Scorecard', 'title_ar' => 'بطاقة التقييم', 'fields' => [
                    ['key' => 'academic', 'label' => 'Academic readiness (0–10)', 'label_ar' => 'الاستعداد الأكاديمي (0–10)', 'type' => 'number', 'required' => true],
                    ['key' => 'readiness', 'label' => 'Learning readiness (0–10)', 'label_ar' => 'الاستعداد للتعلم (0–10)', 'type' => 'number', 'required' => true],
                    ['key' => 'fit', 'label' => 'Fit with school values (0–10)', 'label_ar' => 'التوافق مع قيم المدرسة (0–10)', 'type' => 'number', 'required' => true],
                ]],
            ]],
            'finance_officer' => ['steps' => [
                ['id' => 'checks', 'title' => 'Finance checks', 'title_ar' => 'التدقيق المالي', 'fields' => [
                    ['key' => 'sibling_discount', 'label' => 'Sibling discount applies', 'label_ar' => 'ينطبق خصم الإخوة', 'type' => 'checkbox', 'required' => false],
                    ['key' => 'scholarship', 'label' => 'Scholarship or discount code', 'label_ar' => 'رمز المنحة أو الخصم', 'type' => 'text', 'required' => false],
                ]],
            ]],
            default => ['steps' => [['id' => 'step_1', 'title' => 'Details', 'title_ar' => 'التفاصيل', 'fields' => [
                ['key' => 'notes', 'label' => 'Notes', 'label_ar' => 'ملاحظات', 'type' => 'textarea', 'required' => false],
            ]]]],
        };
    }
}
