<?php

namespace App\Http\Controllers;

use App\Models\Grade;
use App\Models\ReenrolmentCycle;
use App\Models\ReenrolmentRecord;
use App\Services\Reenrolment;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Staff re-enrolment board: open a cycle, send invitations, see who has answered. */
class ReenrolmentController extends Controller
{
    public function index()
    {
        $this->must('reenrolment.view');
        $cycle = ReenrolmentCycle::orderByDesc('academic_year')->first();
        $records = $cycle
            ? ReenrolmentRecord::where('cycle_id', $cycle->id)->with(['student:id,first_name,last_name', 'family:id,name', 'invoice:id,number,status', 'statusChanges'])->get()
            : collect();

        $school = Tenant::school();
        $grades = Grade::orderBy('sort_order')->orderBy('id')->get(['id', 'name']);

        return Inertia::render('Reenrolment/Index', [
            'cycle' => $cycle ? [
                'id' => $cycle->id, 'year' => $cycle->academic_year, 'status' => $cycle->status,
                'opens' => $cycle->opens_on?->format('Y-m-d'), 'closes' => $cycle->closes_on?->format('Y-m-d'),
                'deposit' => Money::format((int) $cycle->deposit_minor, $school->currency),
                'deposit_input' => number_format($cycle->deposit_minor / Money::factor($school->currency), Money::decimals($school->currency), '.', ''),
                'accepting' => $cycle->acceptsAnswers(), 'grade_ids' => $cycle->grade_ids, 'closed_at' => $cycle->closed_at?->format('d M Y'),
            ] : null,
            'summary' => collect(ReenrolmentRecord::STATUSES)->mapWithKeys(fn ($s) => [$s => $records->where('status', $s)->count()]),
            'records' => $records->map(fn ($r) => [
                'id' => $r->id, 'student' => $r->student->first_name.' '.$r->student->last_name, 'family' => $r->family->name,
                'status' => $r->status, 'reason' => $r->reason, 'transport' => $r->needs_transport, 'note' => $r->note,
                'responded' => $r->responded_at?->format('d M H:i'),
                'history' => $r->statusChanges->take(10)->map(fn ($h) => ['from' => $h->from_status, 'to' => $h->to_status, 'actor_type' => $h->actor_type, 'reason' => $h->reason, 'at' => $h->created_at->format('d M H:i')])->values(),
                'invoice' => $r->invoice ? ['id' => $r->invoice->id, 'number' => $r->invoice->number, 'status' => $r->invoice->status] : null,
                'answered_by_staff' => (bool) $r->answered_by,
            ])->values(),
            'canEdit' => (bool) auth('web')->user()?->can('reenrolment.edit'),
            'school' => $school->currency,
            'grades' => $grades->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'isFinal' => $g->id === $grades->last()->id])->values(),
            'decimals' => Money::decimals($school->currency),
        ]);
    }

    public function open(Request $request)
    {
        $this->must('reenrolment.edit');
        $data = $request->validate([
            'academic_year' => 'required|integer|between:2025,2100',
            'opens_on' => 'nullable|date', 'closes_on' => 'nullable|date|after_or_equal:opens_on',
            'deposit' => ['nullable', 'numeric', 'min:0', 'max:1000000', Money::rule(Tenant::school()->currency)],
            'grade_ids' => 'sometimes|required|array|min:1',
            'grade_ids.*' => ['integer', Rule::exists('grades', 'id')->where('school_id', Tenant::id())],
        ]);
        $minor = Money::toMinor((string) ($data['deposit'] ?? '0'), Tenant::school()->currency);
        Reenrolment::openCycle($data['academic_year'], $data['opens_on'] ?? null, $data['closes_on'] ?? null, $minor, $data['grade_ids'] ?? Reenrolment::defaultGradeIds() ?: null);

        return $this->ok(__('reenrolment.cycle_opened'));
    }

    public function send(ReenrolmentRecord $record)
    {
        $this->must('reenrolment.edit');
        if (! Reenrolment::send($record, auth('web')->id()) && $record->status === 'Not sent') {
            return back()->with('error', __('reenrolment.no_contact'));
        }

        return $this->ok(__('reenrolment.invite_sent'));
    }

    public function sendAll(ReenrolmentCycle $cycle)
    {
        $this->must('reenrolment.edit');
        $cycle->records()->where('status', 'Not sent')->get()->each(fn ($r) => Reenrolment::send($r, auth('web')->id()));

        return $this->ok(__('reenrolment.invites_sent'));
    }

    public function close(ReenrolmentCycle $cycle)
    {
        $this->must('reenrolment.edit');
        Reenrolment::close($cycle, auth('web')->id());

        return $this->ok(__('reenrolment.cycle_closed'));
    }

    public function reopen(Request $request, ReenrolmentCycle $cycle)
    {
        $this->must('reenrolment.edit');
        $data = $request->validate(['closes_on' => 'nullable|date|after_or_equal:'.now(Tenant::school()->timezone)->toDateString()]);
        // A closing date already passed would keep the window shut.
        $closes = $data['closes_on'] ?? null;
        if (! $closes && $cycle->closes_on && $cycle->closes_on->toDateString() < now(Tenant::school()->timezone)->toDateString()) {
            $cycle->closes_on = null;
        }
        Reenrolment::reopen($cycle, $closes, auth('web')->id());

        return $this->ok(__('reenrolment.cycle_reopened'));
    }

    public function remind(ReenrolmentCycle $cycle)
    {
        $this->must('reenrolment.edit');

        return $this->ok(__('reenrolment.reminders_sent', ['count' => Reenrolment::remind($cycle, auth('web')->id())]));
    }

    public function answer(Request $request, ReenrolmentRecord $record)
    {
        $this->must('reenrolment.edit');
        $data = $request->validate([
            'status' => 'required|in:Confirmed,Not returning',
            'reason' => 'required_if:status,Not returning|nullable|string|max:300',
            'needs_transport' => 'boolean', 'note' => 'nullable|string|max:500',
        ]);
        if ($data['status'] === 'Confirmed') {
            Reenrolment::confirm($record, (bool) ($data['needs_transport'] ?? false), $data['note'] ?? null, byUserId: auth('web')->id());
        } else {
            Reenrolment::notReturning($record, $data['reason'], byUserId: auth('web')->id());
        }

        return $this->ok(__('reenrolment.answer_recorded'));
    }

    public function removeRecord(ReenrolmentRecord $record)
    {
        $this->must('reenrolment.edit');
        abort_unless($record->status === 'Not sent', 422, __('reenrolment.only_not_sent'));
        $record->delete();

        return $this->ok(__('reenrolment.record_removed'));
    }
}
