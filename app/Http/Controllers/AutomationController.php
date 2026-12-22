<?php

namespace App\Http\Controllers;

use App\Models\Workflow;
use App\Services\Automation;
use App\Models\WorkflowRun;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AutomationController extends Controller
{
    public const TRIGGERS = [
        'inquiry.created' => 'New inquiry created',
        'application.stage_changed' => 'Application changes stage',
        'document.rejected' => 'Document rejected',
        'payment.received' => 'Invoice paid',
        'application.created' => 'Application started',
        'ticket.sla_breached' => 'Support ticket past its SLA',
        'offer.expiring' => 'Offer expires soon',
        'invoice.overdue' => 'Instalment overdue',
    ];

    public const ACTIONS = ['assign' => 'Assign to officer', 'create_task' => 'Create task', 'send_email' => 'Send email', 'send_whatsapp' => 'Send WhatsApp', 'send_sms' => 'Send SMS', 'notify_manager' => 'Notify manager', 'wait' => 'Wait (hours)'];

    /** TRIGGERS and ACTIONS keep the keys; these are the names in the user's language. */
    public static function triggerLabels(): array
    {
        return [
            'inquiry.created' => __('ui.triggers.new_inquiry_created'),
            'application.stage_changed' => __('ui.triggers.application_changes_stage'),
            'document.rejected' => __('ui.triggers.document_rejected'),
            'payment.received' => __('ui.triggers.invoice_paid'),
            'application.created' => __('ui.triggers.application_started'),
            'ticket.sla_breached' => __('ui.triggers.support_ticket_past_its_sla'),
            'offer.expiring' => __('ui.triggers.offer_expires_soon'),
            'invoice.overdue' => __('ui.triggers.instalment_overdue'),
        ];
    }

    public static function actionLabels(): array
    {
        return [
            'assign' => __('ui.actions.assign_to_officer'),
            'create_task' => __('ui.actions.create_task'),
            'send_email' => __('ui.actions.send_email'),
            'send_whatsapp' => __('ui.actions.send_whatsapp'),
            'send_sms' => __('ui.actions.send_sms'),
            'notify_manager' => __('ui.actions.notify_manager'),
            'wait' => __('ui.actions.wait_hours'),
        ];
    }

    public function index()
    {
        $this->must('automation.view');

        return Inertia::render('Automation/Index', [
            'workflows' => Workflow::orderBy('id')->get()->map(fn ($w) => [
                'id' => $w->id, 'name' => $w->name, 'trigger' => $w->trigger,
                'trigger_label' => self::triggerLabels()[$w->trigger] ?? $w->trigger, 'active' => $w->is_active,
                'actions' => collect($w->actions)->map(fn ($a) => ($a['type'] ?? '') === 'condition'
                    ? __('ui.automation_flow.if_else', [
                        'if' => Automation::describe($a),
                        'yes' => collect($a['yes'] ?? [])->map(fn ($x) => self::actionLabels()[$x['type']] ?? $x['type'])->implode(', '),
                        'no' => collect($a['no'] ?? [])->map(fn ($x) => self::actionLabels()[$x['type']] ?? $x['type'])->implode(', '),
                    ])
                    : (self::actionLabels()[$a['type']] ?? $a['type']))->implode(' → '),
                'runs' => WorkflowRun::where('workflow_id', $w->id)->count(),
                'steps' => $w->actions,
            ]),
            'triggers' => self::triggerLabels(),
            'actions' => self::actionLabels(),
            'runs' => WorkflowRun::with('workflow')->latest()->limit(20)->get()->map(fn ($r) => [
                'id' => $r->id, 'workflow' => $r->workflow->name, 'subject' => class_basename($r->subject_type).' #'.$r->subject_id,
                'status' => $r->status, 'at' => $r->created_at->format('d M H:i'), 'log' => $r->log ?? [],
            ]),
            'conditionFields' => Automation::CONDITION_FIELDS,
            'operators' => Automation::OPERATORS,
            'canEdit' => (bool) auth()->user()?->can('automation.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('automation.edit');
        $data = $this->validated($request);

        Workflow::create([
            'name' => $data['name'], 'trigger' => $data['trigger'], 'is_active' => true, 'actions' => self::buildSteps($data),
        ]);

        return $this->ok(__('ui.automation_flow.workflow_created'));
    }

    /** Runs already waiting keep their stored plan, so an edit only affects new runs. */
    public function update(Request $request, Workflow $workflow)
    {
        $this->must('automation.edit');
        $data = $this->validated($request);
        $workflow->update(['name' => $data['name'], 'trigger' => $data['trigger'], 'actions' => self::buildSteps($data)]);

        return $this->ok(__('messaging.flash.workflow_saved'));
    }

    /** Deletes the workflow and its run history (cascade). */
    public function destroy(Workflow $workflow)
    {
        $this->must('automation.edit');
        $workflow->delete();

        return $this->ok(__('messaging.flash.workflow_deleted'));
    }

    private function validated(Request $request): array
    {
        $this->normalise($request);

        return $request->validate([
            'name' => 'required|string|max:120',
            'trigger' => 'required|in:'.implode(',', array_keys(self::TRIGGERS)),
            'actions' => 'required_without:branch|array|max:20',
            'branch' => 'nullable|array',
            'branch.field' => 'required_with:branch|in:'.implode(',', Automation::CONDITION_FIELDS),
            'branch.op' => 'required_with:branch|in:'.implode(',', Automation::OPERATORS),
            'branch.value' => 'nullable|string|max:120',
        ] + self::stepRules('actions') + self::stepRules('branch.yes') + self::stepRules('branch.no'));
    }

    /** A plain action name is turned into a step object. */
    private function normalise(Request $request): void
    {
        $toStep = fn ($items) => is_array($items) ? array_map(fn ($i) => is_string($i) ? ['type' => $i] : $i, $items) : $items;

        if ($request->has('actions')) {
            $request->merge(['actions' => $toStep($request->input('actions'))]);
        }
        if (is_array($branch = $request->input('branch'))) {
            foreach (['yes', 'no'] as $side) {
                if (isset($branch[$side])) {
                    $branch[$side] = $toStep($branch[$side]);
                }
            }
            $request->merge(['branch' => $branch]);
        }
    }

    private static function stepRules(string $prefix): array
    {
        $rules = [
            $prefix.'.*' => 'array',
            $prefix.'.*.type' => 'required|in:'.implode(',', array_keys(self::ACTIONS)),
            $prefix.'.*.title' => 'nullable|string|max:120',
            $prefix.'.*.due_hours' => 'nullable|integer|min:1|max:2160',
            $prefix.'.*.hours' => 'nullable|integer|min:1|max:2160',
        ];
        if ($prefix !== 'actions') {
            $rules[$prefix] = 'nullable|array|max:20';
        }
        foreach (['en', 'ar'] as $lang) {
            $rules[$prefix.'.*.subject_'.$lang] = 'nullable|string|max:200';
            $rules[$prefix.'.*.body_'.$lang] = 'nullable|string|max:2000';
        }

        return $rules;
    }

    private static function buildSteps(array $data): array
    {
        $steps = array_values(array_map(fn ($s) => self::step($s), $data['actions'] ?? []));
        if (! empty($data['branch'])) {
            $b = $data['branch'];
            $steps[] = [
                'type' => 'condition', 'field' => $b['field'], 'op' => $b['op'], 'value' => $b['value'] ?? '',
                'yes' => array_values(array_map(fn ($s) => self::step($s), $b['yes'] ?? [])),
                'no' => array_values(array_map(fn ($s) => self::step($s), $b['no'] ?? [])),
            ];
        }
        abort_unless($steps, 422, __('messaging.automation.no_steps'));

        return $steps;
    }

    /** The step as it is stored. */
    private static function step(array $s): array
    {
        return match ($s['type']) {
            'wait' => ['type' => 'wait', 'hours' => (int) ($s['hours'] ?? 24)],
            'create_task' => ['type' => 'create_task', 'title' => ($s['title'] ?? '') ?: __('messaging.automation.default_task', [], 'en'), 'due_hours' => (int) ($s['due_hours'] ?? 24)],
            'assign' => ['type' => 'assign'],
            'notify_manager' => ['type' => 'notify_manager', 'body_en' => $s['body_en'] ?? ''],
            default => [
                'type' => $s['type'], 'subject_en' => $s['subject_en'] ?? null, 'subject_ar' => $s['subject_ar'] ?? null,
                'body_en' => ($s['body_en'] ?? '') ?: __('messaging.automation.default_body', [], 'en'),
                'body_ar' => ($s['body_ar'] ?? '') ?: __('messaging.automation.default_body', [], 'ar'),
            ],
        };
    }

    /** What this workflow would do for a record. Sends nothing. The record defaults to the newest one for its trigger. */
    public function dryRun(Request $request, Workflow $workflow)
    {
        $this->must('automation.view');

        $model = self::subjectClass($workflow->trigger);
        abort_unless($model, 422, __('ui.automation_flow.this_trigger_has_no_sample'));

        $subject = $request->filled('subject_id')
            ? $model::findOrFail($request->integer('subject_id'))
            : $model::latest('id')->first();
        abort_unless($subject, 422, __('ui.automation_flow.there_is_no_record_to'));

        $result = Automation::dryRun($workflow, $subject);

        return response()->json([
            'subject' => class_basename($model).' #'.$subject->getKey(),
            'decisions' => $result['decisions'],
            'steps' => $result['steps'],
        ]);
    }

    private static function subjectClass(string $trigger): ?string
    {
        return match (explode('.', $trigger)[0]) {
            'inquiry' => \App\Models\Inquiry::class,
            'application' => \App\Models\Application::class,
            'document' => \App\Models\Document::class,
            'payment' => \App\Models\Invoice::class,
            'invoice' => \App\Models\Installment::class,
            'offer' => \App\Models\Offer::class,
            'ticket' => \App\Models\Ticket::class,
            default => null,
        };
    }

    public function toggle(Workflow $workflow)
    {
        $this->must('automation.edit');
        $workflow->update(['is_active' => !$workflow->is_active]);

        return $this->ok(__($workflow->is_active ? 'ui.automation_flow.workflow_on' : 'ui.automation_flow.workflow_off'));
    }
}
