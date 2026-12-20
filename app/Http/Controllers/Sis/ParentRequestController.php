<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Sis\DocumentRequests;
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
            DocumentRequests::request($guardian, $student, $data['type'], $data['note'] ?? null);
        } catch (SisRuleException $e) {
            return back()->withErrors(['request' => $e->getMessage()]);
        }

        return back()->with('success', __('sis_documents.flash_requested'));
    }
}
