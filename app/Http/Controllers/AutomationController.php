<?php

namespace App\Http\Controllers;

use App\Models\Workflow;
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
                'actions' => collect($w->actions)->map(fn ($a) => self::ACTIONS[$a['type']] ?? $a['type'])->implode(' → '),
                'runs' => WorkflowRun::where('workflow_id', $w->id)->count(),
            ]),
            'triggers' => self::TRIGGERS,
            'actions' => self::ACTIONS,
            'runs' => WorkflowRun::with('workflow')->latest()->limit(20)->get()->map(fn ($r) => [
                'id' => $r->id, 'workflow' => $r->workflow->name, 'subject' => class_basename($r->subject_type).' #'.$r->subject_id,
                'status' => $r->status, 'at' => $r->created_at->format('d M H:i'),
            ]),
            'canEdit' => (bool) auth()->user()?->can('automation.edit'),
        ]);
    }

    public function store(Request $request)
    {
        $this->must('automation.edit');
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'trigger' => 'required|in:'.implode(',', array_keys(self::TRIGGERS)),
            'actions' => 'required|array|min:1',
            'actions.*' => 'in:'.implode(',', array_keys(self::ACTIONS)),
        ]);
        Workflow::create([
            'name' => $data['name'], 'trigger' => $data['trigger'], 'is_active' => true,
            'actions' => collect($data['actions'])->map(fn ($t) => ['type' => $t, 'title' => 'Follow up', 'body' => 'Thank you for your message, {parent}. Our team will be in touch.'])->all(),
        ]);

        return $this->ok('Workflow created.');
    }

    public function toggle(Workflow $workflow)
    {
        $this->must('automation.edit');
        $workflow->update(['is_active' => !$workflow->is_active]);

        return $this->ok('Workflow '.($workflow->is_active ? 'on' : 'off').'.');
    }
}
