<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\CorrectionRequest;
use App\Services\CorrectionRequests;
use Illuminate\Http\Request;

/** Staff ask a family to correct fields and re-upload documents. The parent answers in the portal. */
class CorrectionRequestController extends Controller
{
    public function store(Request $request, Application $application)
    {
        $this->must('applications.edit');
        $data = $request->validate([
            'fields' => 'array|max:60', 'fields.*' => 'string|max:120',
            'documents' => 'array|max:60', 'documents.*' => 'integer',
            'note' => 'required|string|max:500',
        ]);

        CorrectionRequests::open($application, $data['fields'] ?? [], $data['documents'] ?? [], $data['note'], $request->user()->id);

        return $this->ok(__('ui.corrections.correction_requested_the_family_has'));
    }
}
