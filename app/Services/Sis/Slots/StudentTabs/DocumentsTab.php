<?php

namespace App\Services\Sis\Slots\StudentTabs;

use App\Models\Student;
use App\Models\DocumentType;
use App\Models\User;
use App\Services\Sis\SisPolicy;
use App\Services\Sis\Slots\Slot;
use App\Services\Sis\StudentProfile;
use Illuminate\Support\Facades\URL;

/** Approved documents of a student (SIS-02). Staff can upload a document, which is approved on arrival. */
class DocumentsTab implements Slot
{
    public function key(): string
    {
        return 'documents';
    }

    public function order(): int
    {
        return 10;
    }

    public function label(): string
    {
        return 'sis_students.tab_documents';
    }

    public function visible(object $viewer, ?object $subject = null): bool
    {
        return $viewer instanceof User && $subject instanceof Student
            && $viewer->can('sis_students.view') && SisPolicy::canSeeStudent($viewer, $subject);
    }

    public function props(object $viewer, ?object $subject = null): array
    {
        $documents = StudentProfile::approvedDocuments($subject)->map(fn ($d) => [
            'id' => $d->id,
            'type' => $d->documentType?->name,
            'fileName' => $d->file_name,
            'reviewedAt' => $d->updated_at?->toDateString(),
            'expiresAt' => $d->expires_at?->toDateString(),
            // Same file route as admissions. Only linked when the viewer may open that file.
            'url' => $d->storage_path && StudentProfile::documentVisible($viewer, $d) ? "/documents/{$d->id}/file" : null,
        ])->values();

        return [
            'documents' => $documents,
            'documentTypes' => DocumentType::orderBy('name')->get(['id', 'name']),
            'canUpload' => $viewer->can('sis_students.edit'),
        ];
    }
}
