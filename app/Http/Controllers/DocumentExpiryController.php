<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Services\DocumentExpiry;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DocumentExpiryController extends Controller
{
    public function index()
    {
        $this->must('documents.view');
        $board = DocumentExpiry::board();
        $row = fn (Document $d) => [
            'id' => $d->id, 'type' => $d->documentType->name, 'file' => $d->file_name,
            'student' => $d->application->student->fullName(), 'applicationId' => $d->application_id, 'expires' => $d->expires_at->toDateString(), 'status' => $d->status,
        ];

        return Inertia::render('Admissions/ExpiryBoard', [
            'groups' => collect($board)->map(fn ($docs) => $docs->map($row)->values())->all(),
            'canEdit' => (bool) auth('web')->user()?->can('documents.edit'),
        ]);
    }

    public function setExpiry(Request $request, Document $document)
    {
        $this->must('documents.edit');
        $data = $request->validate(['expires_at' => 'nullable|date|after:today']);
        $document->update(['expires_at' => $data['expires_at'] ?? null]);

        return $this->ok(__('ui.documents.expiry_date_saved'));
    }
}
