<?php

namespace App\Http\Controllers;

use App\Models\ReenrolmentRecord;
use App\Services\Reenrolment;
use Illuminate\Http\Request;

/** Parent answers for their own children only. */
class ReenrolmentParentController extends Controller
{
    public function confirm(Request $request, ReenrolmentRecord $record)
    {
        $this->ownRecord($request, $record);
        $data = $request->validate(['needs_transport' => 'boolean', 'note' => 'nullable|string|max:500']);
        Reenrolment::confirm($record, (bool) ($data['needs_transport'] ?? false), $data['note'] ?? null, $request->user('parent')->id);

        return back()->with('success', __('reenrolment.parent_confirmed'));
    }

    public function notReturning(Request $request, ReenrolmentRecord $record)
    {
        $this->ownRecord($request, $record);
        $data = $request->validate(['reason' => 'required|string|max:300']);
        Reenrolment::notReturning($record, $data['reason'], $request->user('parent')->id);

        return back()->with('success', __('reenrolment.parent_not_returning'));
    }

    private function ownRecord(Request $request, ReenrolmentRecord $record): void
    {
        $g = $request->user('parent');
        abort_unless($record->family_id === $g->family_id && in_array((int) $record->student_id, $g->visibleStudentIds(), true), 404);
    }
}
