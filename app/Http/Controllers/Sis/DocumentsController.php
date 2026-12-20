<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\IssuedDocument;
use App\Models\Student;
use App\Services\Sis\IssuedDocuments;
use App\Services\Sis\SisPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** SIS > Reports > Documents: transcripts, school letters, authority documents (recorded) and their PDFs. */
class DocumentsController extends Controller
{
    public function transcript(Request $request)
    {
        $this->must('sis_reports.publish');
        $student = $this->visibleStudent($request);
        IssuedDocuments::issueTranscript($student, auth('web')->user());

        return $this->ok(__('sis_reports.document_issued'));
    }

    public function letter(Request $request)
    {
        $this->must('sis_registrar.edit');
        $student = $this->visibleStudent($request);
        $data = $request->validate(['type' => ['required', Rule::in(['enrollment_certificate', 'good_conduct', 'leaving_letter'])]]);
        IssuedDocuments::issueLetter($student, $data['type'], auth('web')->user());

        return $this->ok(__('sis_reports.document_issued'));
    }

    public function authority(Request $request)
    {
        $this->must('sis_registrar.edit');
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(IssuedDocument::TYPES)],
            'authority_ref' => ['required', 'string', 'max:120'],
            'number' => ['required', 'string', 'max:40'],
            'issued_on' => ['required', 'date'],
        ]);
        $student = Student::findOrFail($data['student_id']);
        $this->visibleOrFail($student);
        IssuedDocuments::recordAuthority($student, $data['type'], $data['authority_ref'], $data['number'], new \DateTime($data['issued_on']), auth('web')->user());

        return $this->ok(__('sis_reports.authority_recorded'));
    }

    public function revoke(Request $request)
    {
        $this->must('sis_registrar.edit');
        $document = IssuedDocument::with('student')->findOrFail($request->route('document'));
        $this->visibleOrFail($document->student);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        IssuedDocuments::revoke($document, $data['reason'], auth('web')->user());

        return $this->ok(__('sis_reports.document_revoked'));
    }

    public function download(Request $request)
    {
        $this->mustAny(['sis_registrar.view', 'sis_reports.view']);
        $document = IssuedDocument::with('student')->findOrFail($request->route('document'));
        $this->visibleOrFail($document->student);

        $path = IssuedDocuments::pdfPath($document);
        if (! $path) {
            throw new NotFoundHttpException;
        }

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$document->number.'.pdf"',
        ]);
    }

    private function visibleStudent(Request $request): Student
    {
        $student = Student::findOrFail($request->route('student'));
        $this->visibleOrFail($student);

        return $student;
    }

    private function visibleOrFail(?Student $student): void
    {
        if (! $student || ! SisPolicy::canSeeStudent(auth('web')->user(), $student)) {
            throw new NotFoundHttpException;
        }
    }
}
