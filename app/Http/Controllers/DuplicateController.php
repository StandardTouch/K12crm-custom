<?php

namespace App\Http\Controllers;

use App\Models\Inquiry;
use App\Models\InquiryMerge;
use App\Services\DuplicateMerge;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DuplicateController extends Controller
{
    public function index()
    {
        $this->must('inquiries.merge');

        return Inertia::render('Inquiries/Duplicates', [
            'pairs' => collect(DuplicateMerge::pairs())->map(fn ($p) => [
                'a' => $this->lead($p['a']), 'b' => $this->lead($p['b']), 'different_child' => $p['different_child'],
            ])->values(),
            'recent' => InquiryMerge::with(['winner:id,ref_no', 'loser:id,ref_no'])->latest('id')->limit(20)->get()->map(fn ($m) => [
                'id' => $m->id, 'winner' => $m->winner?->ref_no, 'loser' => $m->loser?->ref_no,
                'at' => $m->created_at->format('d M Y H:i'), 'undone' => (bool) $m->undone_at,
                'can_undo' => ! $m->undone_at && $m->created_at->gt(now()->subDays(DuplicateMerge::UNDO_DAYS)),
            ]),
        ]);
    }

    public function merge(Request $request)
    {
        $this->must('inquiries.merge');
        $data = $request->validate([
            'winner_id' => 'required|integer',
            'loser_id' => 'required|integer',
            'picks' => 'nullable|array',
            'picks.*' => 'in:winner,duplicate',
        ]);
        $winner = Inquiry::findOrFail($data['winner_id']);
        $loser = Inquiry::findOrFail($data['loser_id']);

        DuplicateMerge::merge($winner, $loser, $data['picks'] ?? [], $request->user()->id);

        return redirect('/inquiries/duplicates')->with('success', __('ui.duplicates.leads_merged'));
    }

    public function undo(InquiryMerge $merge, Request $request)
    {
        $this->must('inquiries.merge');
        DuplicateMerge::undo($merge, $request->user()->id);

        return redirect('/inquiries/duplicates')->with('success', __('ui.duplicates.merge_undone'));
    }

    private function lead(Inquiry $i): array
    {
        return [
            'id' => $i->id, 'ref' => $i->ref_no, 'parent' => $i->parent_name, 'child' => $i->child_name,
            'phone' => $i->phone, 'email' => $i->email, 'status' => $i->status, 'created' => $i->created_at->format('d M Y'),
        ];
    }
}
