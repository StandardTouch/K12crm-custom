<?php

namespace App\Services\Sis;

use App\Models\Guardian;
use App\Models\School;
use App\Models\Sis\LetterRequest;
use App\Models\Student;
use App\Models\User;
use App\Services\Pdf;
use App\Support\Tenant;
use Illuminate\Support\Str;

/**
 * Self-service documents (SIS-39): a parent asks for a letter or certificate for a child they may see; the registrar
 * approves or rejects; an approved request is issued as a PDF. The PDF is a plain letter built here. When the report
 * card and issued-documents work (lane C) lands, issue() can hand over to it instead.
 */
class LetterRequests
{
    public const TYPES = ['enrollment_certificate', 'transfer_letter', 'letter'];

    public static function request(Guardian $guardian, Student $student, string $type, ?string $note): LetterRequest
    {
        Sis::assertEnabled();
        if (! in_array($type, self::TYPES, true)) {
            throw new SisRuleException(__('sis_documents.error_type'));
        }
        if (! SisPolicy::canSeeStudent($guardian, $student)) {
            throw new SisRuleException(__('sis_documents.error_not_yours'));
        }

        return LetterRequest::create([
            'student_id' => $student->id, 'guardian_id' => $guardian->id, 'type' => $type,
            'note' => $note ? Str::limit($note, 500, '') : null, 'status' => 'requested',
        ]);
    }

    public static function decide(LetterRequest $request, bool $approve, ?string $reason, User $by): LetterRequest
    {
        Sis::assertEnabled();
        if ($request->status !== 'requested') {
            throw new SisRuleException(__('sis_documents.error_already_decided'));
        }
        if (! $approve && blank($reason)) {
            throw new SisRuleException(__('sis_documents.error_reason_needed'));
        }

        $request->forceFill([
            'status' => $approve ? 'approved' : 'rejected',
            'reject_reason' => $approve ? null : Str::limit((string) $reason, 300, ''),
            'decided_by' => $by->id, 'decided_at' => now(),
        ])->save();
        SisAudit::record('document.'.($approve ? 'approve' : 'reject'), $request, ['status' => 'requested'], ['status' => $request->status, 'reason' => $request->reject_reason], 'ui', $by);
        self::tellFamily($request, $approve ? 'sis_letter_request_approved' : 'sis_letter_request_rejected', $request->status);

        return $request->refresh();
    }

    /** Writes the PDF for an approved request and marks it issued. Issuing twice does nothing new. */
    public static function issue(LetterRequest $request, User $by): LetterRequest
    {
        Sis::assertEnabled();
        if ($request->status === 'issued') {
            return $request;
        }
        if ($request->status !== 'approved') {
            throw new SisRuleException(__('sis_documents.error_not_approved'));
        }

        $student = Student::with('enrollments.grade', 'enrollments.campus')->findOrFail($request->student_id);
        $school = School::findOrFail($request->school_id);
        $enrollment = $student->enrollments->firstWhere('status', 'active');
        $bytes = Pdf::bytes('pdf.sis-letter-request', [
            'school' => $school->name,
            'title' => __('sis_documents.type.'.$request->type),
            'student' => $student->fullName(),
            'studentNo' => $student->student_no,
            'dob' => $student->date_of_birth?->toDateString(),
            'grade' => $enrollment?->grade?->name,
            'campus' => $enrollment?->campus?->name,
            'date' => now()->toDateString(),
            'reference' => 'DOC-'.$request->id,
        ]);

        $dir = storage_path('app/sis-documents/'.$request->school_id);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $dir.'/'.Str::uuid().'.pdf';
        file_put_contents($path, $bytes);

        $request->forceFill(['status' => 'issued', 'issued_path' => $path, 'issued_at' => now()])->save();
        SisAudit::record('document.issue', $request, ['status' => 'approved'], ['status' => 'issued', 'path' => basename($path)], 'ui', $by);
        self::tellFamily($request, 'sis_letter_request_issued', 'issued');

        return $request->refresh();
    }

    /** Tells the guardian who asked, once per step. */
    private static function tellFamily(LetterRequest $request, string $template, string $step): void
    {
        if (! $request->guardian) {
            return;
        }
        Notices::messageGuardian($request->guardian, $request->student_id, 'document', $template, [
            'student.names' => $request->student?->fullName(), 'letter.reason' => (string) $request->reject_reason,
        ] + Notices::label('letter.type', 'sis_documents.type.'.$request->type), 'letter_request:'.$request->id.':'.$step);
    }
}
