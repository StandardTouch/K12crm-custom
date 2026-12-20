<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Models\Sis\Enrollment;
use App\Models\Sis\IssuedDocument;
use App\Models\Sis\ReportCard;
use App\Models\Student;
use App\Models\User;
use App\Services\Pdf;
use App\Support\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Transcripts and school letters. The school's own documents are generated and stored. Documents the education
 * authority issued are recorded only (number, reference, date) and carry a different badge; no PDF is made here.
 * Every document has a number unique within the school. Revoked documents stay on record.
 */
class IssuedDocuments
{
    /** Prefix on the document number for each type. */
    public const PREFIX = [
        'transcript' => 'TR', 'enrollment_certificate' => 'EC', 'good_conduct' => 'GC', 'leaving_letter' => 'LL',
    ];

    /** The transcript: every published result, across all periods, newest year first. */
    public static function transcript(Student $student): array
    {
        $cards = ReportCard::with('period.term.academicYear:id,name')->where('student_id', $student->id)
            ->where('status', 'published')->get()
            ->sortBy(fn (ReportCard $c) => $c->period?->starts_on)
            ->map(fn (ReportCard $c) => [
                'period' => $c->period?->name,
                'year' => $c->period?->term?->academicYear?->name,
                'results' => $c->data['results'] ?? [],
            ])->values()->all();

        return [
            'student' => [
                'name' => $student->fullName(),
                'nameAr' => trim(($student->first_name_ar ?? '').' '.($student->last_name_ar ?? '')) ?: null,
                'studentNo' => $student->student_no,
                'dob' => $student->date_of_birth?->toDateString(),
            ],
            'school' => Tenant::school()?->name,
            'periods' => $cards,
        ];
    }

    /** Makes the transcript PDF and records it. */
    public static function issueTranscript(Student $student, User $by): IssuedDocument
    {
        Sis::assertEnabled();

        return self::issue('transcript', $student, $by, fn () => Pdf::bytes('pdf.transcript', ['data' => self::transcript($student)]));
    }

    /**
     * A school letter. enrollment_certificate needs an active enrolment; leaving_letter needs one that has ended;
     * good_conduct needs any enrolment.
     */
    public static function issueLetter(Student $student, string $type, User $by): IssuedDocument
    {
        Sis::assertEnabled();
        if (! in_array($type, ['enrollment_certificate', 'good_conduct', 'leaving_letter'], true)) {
            throw ValidationException::withMessages(['type' => __('sis_reports.error_letter_type')]);
        }

        $enrollment = Enrollment::with('grade:id,name', 'campus:id,name')->where('student_id', $student->id)->orderByDesc('starts_on')->first();
        $ok = match ($type) {
            'enrollment_certificate' => $enrollment?->status === 'active',
            'leaving_letter' => $enrollment !== null && in_array($enrollment->status, ['withdrawn', 'transferred', 'graduated', 'completed'], true),
            default => $enrollment !== null,
        };
        if (! $ok) {
            throw ValidationException::withMessages(['student' => __('sis_reports.error_letter_status')]);
        }

        $data = [
            'school' => Tenant::school()?->name,
            'student' => ['name' => $student->fullName(), 'nameAr' => trim(($student->first_name_ar ?? '').' '.($student->last_name_ar ?? '')) ?: null, 'studentNo' => $student->student_no],
            'enrollment' => [
                'grade' => $enrollment->grade?->name, 'campus' => $enrollment->campus?->name,
                'startsOn' => $enrollment->starts_on?->toDateString(), 'endsOn' => $enrollment->ends_on?->toDateString(),
            ],
            'type' => $type,
        ];

        return self::issue($type, $student, $by, fn () => Pdf::bytes('pdf.letter', ['data' => $data]));
    }

    /** Records a document the education authority issued. No PDF is stored. */
    public static function recordAuthority(Student $student, string $type, string $authorityRef, string $number, \DateTimeInterface $issuedAt, User $by): IssuedDocument
    {
        Sis::assertEnabled();
        $document = IssuedDocument::create([
            'school_id' => Tenant::id(), 'student_id' => $student->id, 'type' => $type, 'issuer_type' => 'authority',
            'authority_ref' => mb_substr($authorityRef, 0, 120), 'number' => mb_substr($number, 0, 40),
            'issued_by' => $by->id, 'issued_at' => $issuedAt,
        ]);
        SisAudit::record('sis.documents.authority', $document, null, $document->toArray(), 'ui', $by);

        return $document;
    }

    /** Revokes a school document. Its record and PDF stay; the list shows it as revoked. */
    public static function revoke(IssuedDocument $document, string $reason, User $by): IssuedDocument
    {
        Sis::assertEnabled();
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('sis_reports.error_reason_required')]);
        }
        $before = $document->toArray();
        $document->forceFill(['revoked_at' => now(), 'revoke_reason' => mb_substr($reason, 0, 255)])->save();
        SisAudit::record('sis.documents.revoke', $document, $before, $document->fresh()->toArray(), 'ui', $by);

        return $document->fresh();
    }

    public static function pdfPath(IssuedDocument $document): ?string
    {
        return $document->pdf_path && Storage::disk('local')->exists($document->pdf_path) ? $document->pdf_path : null;
    }

    private static function issue(string $type, Student $student, User $by, callable $render): IssuedDocument
    {
        return DB::transaction(function () use ($type, $student, $by, $render) {
            $number = self::nextNumber($type);
            $document = IssuedDocument::create([
                'school_id' => Tenant::id(), 'student_id' => $student->id, 'type' => $type, 'issuer_type' => 'school',
                'number' => $number, 'issued_by' => $by->id, 'issued_at' => now(), 'is_demo' => false,
            ]);
            $path = 'sis/'.Tenant::id().'/documents/'.$number.'.pdf';
            Storage::disk('local')->put($path, $render());
            $document->forceFill(['pdf_path' => $path])->save();
            SisAudit::record('sis.documents.issue', $document, null, $document->toArray(), 'ui', $by);

            return $document;
        });
    }

    /** Next number for a type in this school, e.g. TR-2026-00007. Counted under a lock so two issues do not clash. */
    private static function nextNumber(string $type): string
    {
        $count = IssuedDocument::lockForUpdate()->count() + 1;

        return (self::PREFIX[$type] ?? 'DOC').'-'.now()->format('Y').'-'.str_pad((string) $count, 5, '0', STR_PAD_LEFT);
    }
}
