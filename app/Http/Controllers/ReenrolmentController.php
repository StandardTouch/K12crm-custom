<?php

namespace App\Http\Controllers;

use App\Models\ReenrolmentCycle;
use App\Models\ReenrolmentRecord;
use App\Services\Reenrolment;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Staff re-enrolment board: open a cycle, send invitations, see who has answered. */
class ReenrolmentController extends Controller
{
    public function index()
    {
        $this->must('reenrolment.view');
        $cycle = ReenrolmentCycle::orderByDesc('academic_year')->first();
        $records = $cycle
            ? ReenrolmentRecord::where('cycle_id', $cycle->id)->with(['student:id,first_name,last_name', 'family:id,name', 'statusChanges'])->get()
            : collect();

        return Inertia::render('Reenrolment/Index', [
            'cycle' => $cycle ? [
                'id' => $cycle->id, 'year' => $cycle->academic_year, 'status' => $cycle->status,
                'opens' => $cycle->opens_on?->format('Y-m-d'), 'closes' => $cycle->closes_on?->format('Y-m-d'),
                'deposit' => $cycle->deposit_minor,
            ] : null,
            'summary' => collect(ReenrolmentRecord::STATUSES)->mapWithKeys(fn ($s) => [$s => $records->where('status', $s)->count()]),
            'records' => $records->map(fn ($r) => [
                'id' => $r->id, 'student' => $r->student->first_name.' '.$r->student->last_name, 'family' => $r->family->name,
                'status' => $r->status, 'reason' => $r->reason, 'transport' => $r->needs_transport, 'note' => $r->note,
                'responded' => $r->responded_at?->format('d M H:i'),
                'history' => $r->statusChanges->take(10)->map(fn ($h) => ['from' => $h->from_status, 'to' => $h->to_status, 'actor_type' => $h->actor_type, 'reason' => $h->reason, 'at' => $h->created_at->format('d M H:i')])->values(),
            ])->values(),
            'canEdit' => (bool) auth('web')->user()?->can('reenrolment.edit'),
            'school' => Tenant::school()->currency,
        ]);
    }

    public function open(Request $request)
    {
        $this->must('reenrolment.edit');
        $data = $request->validate([
            'academic_year' => 'required|integer|between:2025,2100',
            'opens_on' => 'nullable|date', 'closes_on' => 'nullable|date|after_or_equal:opens_on',
            'deposit' => 'nullable|numeric|min:0|max:1000000',
        ]);
        $minor = \App\Support\Money::toMinor((string) ($data['deposit'] ?? '0'), Tenant::school()->currency);
        Reenrolment::openCycle($data['academic_year'], $data['opens_on'] ?? null, $data['closes_on'] ?? null, $minor);

        return $this->ok('Re-enrolment window opened.');
    }

    public function send(ReenrolmentRecord $record)
    {
        $this->must('reenrolment.edit');
        Reenrolment::send($record, auth('web')->id());

        return $this->ok('Invitation sent.');
    }

    public function sendAll(ReenrolmentCycle $cycle)
    {
        $this->must('reenrolment.edit');
        $cycle->records()->where('status', 'Not sent')->get()->each(fn ($r) => Reenrolment::send($r, auth('web')->id()));

        return $this->ok('Invitations sent.');
    }
}
