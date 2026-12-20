<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\DocumentRequest;
use App\Models\Student;
use App\Services\Sis\DocumentRequests;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use App\Services\Sis\SisExportLog;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The registrar's queue for parents' document requests, and parents' requests from their own portal (SIS-39). */
class DocumentsController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_registrar.view');
        $status = in_array($request->query('status'), ['requested', 'approved', 'issued', 'rejected'], true) ? (string) $request->query('status') : 'requested';

        $rows = DocumentRequest::with('student:id,student_no,first_name,last_name')->where('status', $status)->orderBy('id')->paginate(50)->withQueryString();

        return Inertia::render('Sis/Documents/Index', [
            'status' => $status,
            'requests' => [
                'data' => $rows->getCollection()->map(fn (DocumentRequest $r) => [
                    'id' => $r->id, 'type' => $r->type, 'status' => $r->status, 'note' => $r->note,
                    'studentNo' => $r->student?->student_no, 'studentName' => $r->student?->fullName(),
                    'createdOn' => $r->created_at?->toDateString(), 'rejectReason' => $r->reject_reason,
                ])->values(),
                'links' => $rows->linkCollection()->toArray(),
                'meta' => ['total' => $rows->total()],
            ],
            'can' => ['edit' => (bool) auth('web')->user()?->can('sis_registrar.edit'), 'export' => (bool) auth('web')->user()?->can('sis_registrar.export')],
        ]);
    }

    public function decide(Request $request)
    {
        $this->must('sis_registrar.edit');
        $doc = DocumentRequest::findOrFail($request->route('document'));
        $data = $request->validate(['approve' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:300']]);
        try {
            DocumentRequests::decide($doc, (bool) $data['approve'], $data['reason'] ?? null, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_documents.flash_decided'));
    }

    public function issue(Request $request)
    {
        $this->must('sis_registrar.edit');
        $doc = DocumentRequest::findOrFail($request->route('document'));
        try {
            DocumentRequests::issue($doc, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_documents.flash_issued'));
    }

    /** Downloads an issued letter. Needs export permission and a reason, which is logged. */
    public function file(Request $request)
    {
        $this->must('sis_registrar.export');
        $doc = DocumentRequest::findOrFail($request->route('document'));
        abort_unless($doc->status === 'issued' && $doc->issued_path && is_file($doc->issued_path), 404);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);
        SisExportLog::record('document.file', $data['reason'], 1, ['document' => $doc->id], auth('web')->user());

        return response()->download($doc->issued_path, "letter-{$doc->id}.pdf");
    }
}
