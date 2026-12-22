<?php

namespace App\Http\Controllers;

use App\Models\DocumentType;
use App\Services\RegistrationChecklist;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Settings > Registration checklist: what must be in hand before a student is enrolled. */
class RegistrationChecklistController extends Controller
{
    public function index()
    {
        $this->must('settings.edit');

        return Inertia::render('Settings/RegistrationChecklist', [
            'items' => RegistrationChecklist::items(),
            'documentTypes' => DocumentType::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request)
    {
        $this->must('settings.edit');
        $data = $request->validate([
            'items' => 'required|array|min:1|max:20',
            'items.*.key' => 'nullable|string|max:40',
            'items.*.label_en' => 'required|string|max:80',
            'items.*.label_ar' => 'nullable|string|max:80',
            'items.*.required' => 'boolean',
            'items.*.document_type_id' => 'nullable|integer',
        ]);
        // The school scope makes another school's document type disappear from the count.
        $ids = collect($data['items'])->pluck('document_type_id')->filter()->unique();
        abort_if(DocumentType::whereIn('id', $ids)->count() !== $ids->count(), 404);

        RegistrationChecklist::save($data['items']);

        return $this->ok(__('admissions_flow.checklist_saved'));
    }
}
