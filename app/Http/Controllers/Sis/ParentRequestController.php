<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\Sis\LetterRequest;
use App\Models\Student;
use App\Services\Sis\LetterRequests;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\SisRuleException;
use Illuminate\Http\Request;

/** A parent asks for a document for a child they may see (SIS-39). Parent guard only. */
class ParentRequestController extends Controller
{
    public function store(Request $request)
    {
        $guardian = auth('parent')->user();
        $student = Student::findOrFail($request->route('student'));
        $data = $request->validate(['type' => ['required', 'string'], 'note' => ['nullable', 'string', 'max:500']]);
        try {
            LetterRequests::request($guardian, $student, $data['type'], $data['note'] ?? null);
        } catch (SisRuleException $e) {
            return back()->withErrors(['request' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_documents.flash_requested'));
    }

    /** An issued letter, through a signed link. */
    public function file(Request $request)
    {
        $guardian = auth('parent')->user();
        abort_unless($guardian instanceof Guardian, 404);
        $letter = LetterRequest::with('student')->findOrFail($request->route('letterRequest'));
        abort_unless($letter->status === 'issued' && $letter->issued_path && is_file($letter->issued_path)
            && $letter->student && SisPolicy::canSeeStudent($guardian, $letter->student), 404);

        return response()->file($letter->issued_path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="letter-'.$letter->id.'.pdf"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
