<?php

namespace App\Http\Controllers;

use App\Models\CorrectionRequest;
use App\Services\CorrectionRequests;
use Illuminate\Http\Request;

/** The parent sends the corrections. Only the fields and documents that were asked for are accepted. */
class ParentCorrectionController extends Controller
{
    public function resubmit(Request $request, CorrectionRequest $correction)
    {
        abort_unless(\App\Services\ParentAccess::canSeeApplication($request->user('parent'), $correction->application), 404);
        abort_unless($correction->status === 'Open', 404);

        $data = $request->validate(['answers' => 'array', 'answers.*' => 'nullable|string|max:2000']);
        CorrectionRequests::resubmit($correction, $data['answers'] ?? []);

        return redirect('/parent')->with('success', __('ui.corrections.thank_you_your_corrections_have'));
    }
}
