<?php

namespace App\Http\Controllers;

use App\Models\ReenrolmentRecord;
use App\Services\Reenrolment;
use Illuminate\Http\Request;

/** Parent answers for their own children only. */
class ReenrolmentParentController extends Controller
{
    public function index(Request $request)
    {
        $family = $request->user('parent')->family_id;

        return response()->json(['records' => ReenrolmentRecord::where('family_id', $family)->with(['student:id,first_name', 'cycle:id,academic_year,deposit_minor,status'])->get()
            ->map(fn ($r) => ['id' => $r->id, 'student' => $r->student->first_name, 'year' => $r->cycle->academic_year, 'status' => $r->status, 'deposit_minor' => $r->cycle->deposit_minor, 'cycle_status' => $r->cycle->status])]);
    }

    public function confirm(Request $request, ReenrolmentRecord $record)
    {
        $this->ownRecord($request, $record);
        $data = $request->validate(['needs_transport' => 'boolean', 'note' => 'nullable|string|max:500']);
        Reenrolment::confirm($record, (bool) ($data['needs_transport'] ?? false), $data['note'] ?? null);

        return response()->json(['ok' => true]);
    }

    public function notReturning(Request $request, ReenrolmentRecord $record)
    {
        $this->ownRecord($request, $record);
        $data = $request->validate(['reason' => 'required|string|max:300']);
        Reenrolment::notReturning($record, $data['reason']);

        return response()->json(['ok' => true]);
    }

    private function ownRecord(Request $request, ReenrolmentRecord $record): void
    {
        abort_unless($record->family_id === $request->user('parent')->family_id, 404);
    }
}
