<?php

namespace App\Http\Controllers;

use App\Models\AutopilotChannel;
use App\Models\Inquiry;
use App\Models\LeadMemory;
use App\Models\Playbook;
use App\Models\Tag;
use App\Models\TagSuggestion;
use App\Services\Ai;
use App\Services\AiSales\Autopilot;
use App\Services\AiSales\Coach;
use App\Services\AiSales\Forecast;
use App\Services\AiSales\Memory;
use App\Services\AiSales\OpportunityQueue;
use App\Services\AiSales\Tags;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Every endpoint checks the permission and the school's switches on the server. Hiding a button is never the control.
 */
class AiSalesController extends Controller
{
    private function gate(string $feature, string $permission): void
    {
        $this->must($permission);
        if (! Ai::feature($feature)) {
            throw new \App\Exceptions\FeatureOff($feature);
        }
    }

    /** Everything the AI Sales panel on a lead needs, in one call. Safe with AI off: it shows rules-based items only. */
    public function workspace(Inquiry $inquiry)
    {
        $this->must('inquiries.view');
        $on = fn ($f) => Ai::feature($f);

        $mode = AutopilotChannel::where('inquiry_id', $inquiry->id)->where('state', 'Active')->exists() ? 'autopilot' : ($on('reply_drafts') ? 'assistant' : 'coach');

        return response()->json([
            'engine' => (bool) Ai::aiSettings()['enabled'],
            'features' => collect(array_keys(Ai::FEATURES))->mapWithKeys(fn ($f) => [$f => $on($f)]),
            'mode' => $mode,
            'forecast' => $on('forecast') ? Forecast::latest($inquiry) : null,
            'memory' => LeadMemory::where('inquiry_id', $inquiry->id)->where('status', '!=', 'superseded')->latest()->get(),
            'tags' => Tags::forLeads([$inquiry->id])[$inquiry->id] ?? [],
            'suggestions' => TagSuggestion::with('tag')->where('inquiry_id', $inquiry->id)->where('status', 'pending')->get(),
            'channels' => AutopilotChannel::where('inquiry_id', $inquiry->id)->get(['id', 'channel', 'state', 'pause_reason', 'followups_sent', 'followup_limit', 'goal']),
            'allTags' => Tag::orderBy('name')->get(['id', 'name', 'colour']),
        ]);
    }

    // ---- Coach ----
    public function briefing(Inquiry $inquiry)
    {
        $this->gate('briefing', 'ai.coach');

        return response()->json(Coach::briefing($inquiry));
    }

    public function replyFeedback(Request $request, Inquiry $inquiry)
    {
        $this->gate('reply_feedback', 'ai.coach');
        $d = $request->validate(['draft' => 'required|string|max:2000']);

        return response()->json(Coach::replyFeedback($inquiry, $d['draft']));
    }

    public function stageCoaching(Request $request, Inquiry $inquiry)
    {
        $this->gate('stage_coaching', 'ai.coach');
        $d = $request->validate(['stage' => 'required|in:qualification,pre_tour,post_tour,fee_objection,offer_acceptance']);

        return response()->json(Coach::stageCoaching($inquiry, $d['stage']));
    }

    public function rolePlay(Request $request)
    {
        $this->gate('role_play', 'ai.coach');
        $d = $request->validate(['scenario' => 'required|string|max:200', 'message' => 'required|string|max:800']);

        return response()->json(Coach::rolePlay($d['scenario'], $d['message']));
    }

    public function managerReview()
    {
        $this->gate('manager_review', 'ai.review');

        return response()->json(['items' => Coach::managerReview()]);
    }

    // ---- Assistant ----
    public function draft(Request $request, Inquiry $inquiry)
    {
        $this->gate('reply_drafts', 'ai.assist');
        $d = $request->validate(['channel' => 'required|in:whatsapp,email']);

        return response()->json(Coach::draftReply($inquiry, $d['channel']));
    }

    public function handover(Inquiry $inquiry)
    {
        $this->gate('handover_notes', 'ai.assist');

        return response()->json(Coach::handoverNote($inquiry));
    }

    // ---- Lead memory ----
    public function memoryStore(Request $request, Inquiry $inquiry)
    {
        $this->must('inquiries.edit');
        $d = $request->validate(['kind' => 'required|in:'.implode(',', Memory::KINDS), 'text' => 'required|string|max:500']);
        Memory::add($inquiry->id, $d['kind'], $d['text'], 'staff', auth('web')->id());

        return $this->ok(__('aiSales.saved'));
    }

    public function memoryConfirm(LeadMemory $memory)
    {
        $this->must('inquiries.edit');
        Memory::confirm($memory, auth('web')->id());

        return $this->ok(__('aiSales.saved'));
    }

    public function memoryEdit(Request $request, LeadMemory $memory)
    {
        $this->must('inquiries.edit');
        $d = $request->validate(['text' => 'required|string|max:500']);
        Memory::edit($memory, $d['text'], auth('web')->id());

        return $this->ok(__('aiSales.saved'));
    }

    /** Facts the assistant found in the lead's messages. Saved as unconfirmed until staff confirm them. */
    public function memoryExtract(Inquiry $inquiry)
    {
        $this->gate('tasks_tags_facts', 'ai.assist');
        $text = mb_strtolower($inquiry->message ?? '');
        $n = 0;
        foreach (['fee' => ['objection', 'Asked about fees'], 'sibling' => ['fact', 'Has a sibling'], 'bus' => ['preference', 'Wants school transport']] as $word => [$kind, $note]) {
            if (str_contains($text, $word) && !LeadMemory::where('inquiry_id', $inquiry->id)->where('text', $note)->exists()) {
                Memory::add($inquiry->id, $kind, $note, 'ai', null, ['from' => 'inquiry_message']);
                $n++;
            }
        }

        return response()->json(['added' => $n]);
    }

    // ---- Tags ----
    public function tagStore(Request $request)
    {
        $this->must('tags.manage');
        $d = $request->validate(['name' => 'required|string|max:60', 'colour' => 'nullable|string|max:12', 'is_factual' => 'boolean', 'ai_can_apply' => 'boolean']);
        Tag::firstOrCreate(['name' => $d['name']], ['colour' => $d['colour'] ?? '#8E3A9D', 'is_factual' => $d['is_factual'] ?? false, 'ai_can_apply' => $d['ai_can_apply'] ?? false]);

        return $this->ok(__('aiSales.saved'));
    }

    public function tagApply(Request $request, Inquiry $inquiry)
    {
        $this->must('tags.apply');
        $d = $request->validate(['tag_id' => 'required|integer', 'on' => 'required|boolean']);
        $tag = Tag::findOrFail($d['tag_id']);
        $d['on'] ? Tags::apply($inquiry, $tag, 'staff', auth('web')->id()) : Tags::remove($inquiry, $tag);

        return $this->ok(__('aiSales.saved'));
    }

    public function tagSuggest(Inquiry $inquiry)
    {
        $this->gate('tasks_tags_facts', 'ai.assist');

        return response()->json(['added' => Tags::suggest($inquiry)]);
    }

    public function suggestionDecide(Request $request, TagSuggestion $suggestion)
    {
        $this->must('tags.apply');
        $d = $request->validate(['approve' => 'required|boolean']);
        Tags::decide($suggestion, $d['approve'], auth('web')->id());

        return $this->ok(__('aiSales.saved'));
    }

    // ---- Leads board, list and queue ----
    public function leads(Request $request)
    {
        $this->must('inquiries.view');
        $f = $request->validate(['view' => 'nullable|in:board,list', 'tag' => 'nullable|integer', 'tier' => 'nullable|string', 'owner' => 'nullable|integer', 'q' => 'nullable|string|max:80']);
        $leads = Inquiry::with(['grade', 'campus', 'assignee'])->latest()
            ->when($f['owner'] ?? null, fn ($q, $v) => $q->where('assignee_id', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('child_name', 'like', "%$v%")->orWhere('parent_name', 'like', "%$v%")->orWhere('ref_no', 'like', "%$v%")))
            ->when($f['tag'] ?? null, fn ($q, $v) => $q->whereIn('id', \DB::table('taggables')->where('tag_id', $v)->where('taggable_type', (new Inquiry)->getMorphClass())->pluck('taggable_id')))
            ->limit(300)->get();

        $tags = Tags::forLeads($leads->pluck('id')->all());
        $states = AutopilotChannel::whereIn('inquiry_id', $leads->pluck('id'))->get()->groupBy('inquiry_id');
        $showTier = Ai::feature('forecast');
        $rows = $leads->map(fn ($l) => [
            'id' => $l->id, 'ref_no' => $l->ref_no, 'child_name' => $l->child_name, 'parent_name' => $l->parent_name,
            'campus' => $l->campus?->name, 'grade' => $l->grade?->name, 'status' => $l->status, 'tags' => $tags[$l->id] ?? [],
            'tier' => $showTier ? Forecast::latest($l)->tier : null,
            'channels' => ($states[$l->id] ?? collect())->mapWithKeys(fn ($c) => [$c->channel => $c->state])->all(),
            'owner_initials' => $l->assignee ? collect(explode(' ', $l->assignee->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') : null,
            'last_contact_days' => (int) ($l->last_parent_contact_at ?? $l->created_at)->diffInDays(now()), 'next_task_due' => null, 'next_task_overdue' => false, 'url' => '/inquiries/'.$l->id,
        ])->filter(fn ($r) => !($f['tier'] ?? null) || $r['tier'] === $f['tier'])->values();

        return Inertia::render('AiSales/Leads', [
            'leads' => $rows, 'view' => $f['view'] ?? 'board', 'filters' => $f,
            'stages' => ['New', 'Contacted', 'Follow-up', 'Tour Booked', 'Application Started', 'Waitlisted', 'Enrolled', 'Lost'],
            'tags' => Tag::orderBy('name')->get(['id', 'name', 'colour']),
            'staff' => \App\Models\User::query()->staffOf(\App\Support\Tenant::id())->orderBy('users.name')->get(['users.id', 'users.name']),
            'engineOn' => Ai::feature('forecast'),
        ]);
    }

    public function queue(Request $request)
    {
        $this->must('inquiries.view');
        if (! Ai::feature('queue')) {
            throw new \App\Exceptions\FeatureOff('queue');
        }

        return Inertia::render('AiSales/Queue', ['items' => OpportunityQueue::forUser(auth('web')->id())]);
    }

    // ---- Autopilot ----
    public function autopilotEnable(Request $request, Inquiry $inquiry)
    {
        $this->gate('autopilot', 'ai.autopilot.enable');
        $d = $request->validate(['channel' => 'required|in:whatsapp,email', 'goal' => 'nullable|string|max:200']);
        $ch = Autopilot::enable($inquiry, $d['channel'], auth('web')->id(), $d['goal'] ?? null);
        Autopilot::plan($ch);

        return $this->ok(__('aiSales.autopilot_on'));
    }

    public function autopilotStop(Request $request, AutopilotChannel $channel)
    {
        $this->must('ai.autopilot.enable');
        Autopilot::pause($channel, 'staff_paused', 'Paused');

        return $this->ok(__('aiSales.autopilot_off'));
    }

    // ---- Playbooks ----
    public function playbookStore(Request $request)
    {
        $this->must('settings.edit');
        $d = $request->validate(['stage' => 'required|in:qualification,pre_tour,post_tour,fee_objection,offer_acceptance', 'title_en' => 'required|string|max:200', 'body_en' => 'required|string|max:3000', 'title_ar' => 'nullable|string|max:200', 'body_ar' => 'nullable|string|max:3000']);
        Playbook::create($d);

        return $this->ok(__('aiSales.saved'));
    }

    public function playbookUpdate(Request $request, Playbook $playbook)
    {
        $this->must('settings.edit');
        $d = $request->validate(['stage' => 'required|in:qualification,pre_tour,post_tour,fee_objection,offer_acceptance', 'title_en' => 'required|string|max:200', 'body_en' => 'required|string|max:3000', 'title_ar' => 'nullable|string|max:200', 'body_ar' => 'nullable|string|max:3000']);
        $playbook->update($d + ['status' => 'draft', 'approved_by' => null]);

        return $this->ok(__('aiSales.saved'));
    }

    public function playbookApprove(Playbook $playbook)
    {
        $this->must('ai.playbooks.approve');
        $playbook->update(['status' => 'approved', 'approved_by' => auth('web')->id()]);

        return $this->ok(__('aiSales.saved'));
    }
}
