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

    public function index()
    {
        $this->must('automation.view');

        return Inertia::render('Automation/Index', [
            'workflows' => Workflow::orderBy('id')->get()->map(fn ($w) => [
                'id' => $w->id, 'name' => $w->name, 'trigger' => $w->trigger,
                'trigger_label' => self::TRIGGERS[$w->trigger] ?? $w->trigger, 'active' => $w->is_active,
                'actions' => collect($w->actions)->map(fn ($a) => ($a['type'] ?? '') === 'condition'
                    ? 'If '.Automation::describe($a).' → '.collect($a['yes'] ?? [])->map(fn ($x) => self::ACTIONS[$x['type']] ?? $x['type'])->implode(', ').' / else '.collect($a['no'] ?? [])->map(fn ($x) => self::ACTIONS[$x['type']] ?? $x['type'])->implode(', ')
                    : (self::ACTIONS[$a['type']] ?? $a['type']))->implode(' → '),
                'runs' => WorkflowRun::where('workflow_id', $w->id)->count(),
            ]),
            'triggers' => self::TRIGGERS,
            'actions' => self::ACTIONS,
            'runs' => WorkflowRun::with('workflow')->latest()->limit(20)->get()->map(fn ($r) => [
                'id' => $r->id, 'workflow' => $r->workflow->name, 'subject' => class_basename($r->subject_type).' #'.$r->subject_id,
                'status' => $r->status, 'at' => $r->created_at->format('d M H:i'),
            ]),
            'conditionFields' => Automation::CONDITION_FIELDS,
            'operators' => Automation::OPERATORS,
            'canEdit' => (bool) auth()->user()?->can('automation.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('automation.edit');
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'trigger' => 'required|in:'.implode(',', array_keys(self::TRIGGERS)),
            'actions' => 'required_without:branch|array',
            'actions.*' => 'in:'.implode(',', array_keys(self::ACTIONS)),
            'branch' => 'nullable|array',
            'branch.field' => 'required_with:branch|in:'.implode(',', Automation::CONDITION_FIELDS),
            'branch.op' => 'required_with:branch|in:'.implode(',', Automation::OPERATORS),
            'branch.value' => 'nullable|string|max:120',
            'branch.yes' => 'nullable|array',
            'branch.yes.*' => 'in:'.implode(',', array_keys(self::ACTIONS)),
            'branch.no' => 'nullable|array',
            'branch.no.*' => 'in:'.implode(',', array_keys(self::ACTIONS)),
        ]);

        $steps = collect($data['actions'] ?? [])->map(fn ($t) => self::step($t))->all();
        if (! empty($data['branch'])) {
            $b = $data['branch'];
            $steps[] = [
                'type' => 'condition', 'field' => $b['field'], 'op' => $b['op'], 'value' => $b['value'] ?? '',
                'yes' => collect($b['yes'] ?? [])->map(fn ($t) => self::step($t))->values()->all(),
                'no' => collect($b['no'] ?? [])->map(fn ($t) => self::step($t))->values()->all(),
            ];
        }
        abort_unless($steps, 422, 'Add at least one step.');

        Workflow::create([
            'name' => $data['name'], 'trigger' => $data['trigger'], 'is_active' => true, 'actions' => $steps,
        ]);

        return $this->ok('Workflow created.');
    }

    /** The step as it is stored. Wait steps get a default of 24 hours. */
    private static function step(string $type): array
    {
        return match ($type) {
            'wait' => ['type' => 'wait', 'hours' => 24],
            default => ['type' => $type, 'title' => 'Follow up', 'body' => 'Thank you for your message, {parent}. Our team will be in touch.'],
        };
    }

    /** What this workflow would do for a record. Sends nothing. The record defaults to the newest one for its trigger. */
    public function dryRun(Request $request, Workflow $workflow)
    {
        $this->must('automation.view');

        $model = self::subjectClass($workflow->trigger);
        abort_unless($model, 422, 'This trigger has no sample records to test on.');

        $subject = $request->filled('subject_id')
            ? $model::findOrFail($request->integer('subject_id'))
            : $model::latest('id')->first();
        abort_unless($subject, 422, 'There is no record to test on yet.');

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

        return $this->ok('Workflow '.($workflow->is_active ? 'on' : 'off').'.');
    }
}
