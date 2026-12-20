<?php

namespace App\Services\Sis;

use App\Models\Application;
use App\Models\Document;
use App\Models\School;
use App\Models\Sis\AuditLog;
use App\Models\Student;
use App\Models\User;
use App\Services\DocumentFiles;
use App\Support\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The full student master record (SIS-02): identity, IDs per country, photo, custom fields and approved documents.
 * Identity edits are always audited with before and after values. National IDs are masked in the audit trail.
 */
class StudentProfile
{
    /** Plain identity fields a registrar may edit. */
    public const IDENTITY = ['first_name', 'last_name', 'first_name_ar', 'last_name_ar', 'preferred_name', 'date_of_birth',
        'gender', 'nationality', 'id_type', 'previous_school'];

    /**
     * School-defined custom fields, from the setting sis.custom_fields. Each entry: key, label_en, label_ar,
     * type (text | date | select), options (select only). Malformed entries are skipped.
     *
     * @return list<array{key: string, label_en: string, label_ar: string, type: string, options: list<string>}>
     */
    public static function customFields(?School $school = null): array
    {
        $school ??= Tenant::school();
        $raw = $school?->setting('sis.custom_fields', []);

        return collect(is_array($raw) ? $raw : [])
            ->filter(fn ($f) => is_array($f) && preg_match('/^[a-z][a-z0-9_]{1,40}$/', (string) ($f['key'] ?? '')) && in_array($f['type'] ?? 'text', ['text', 'date', 'select'], true))
            ->map(fn (array $f) => [
                'key' => (string) $f['key'],
                'label_en' => (string) ($f['label_en'] ?? $f['key']),
                'label_ar' => (string) ($f['label_ar'] ?? $f['label_en'] ?? $f['key']),
                'type' => (string) ($f['type'] ?? 'text'),
                'options' => array_values(array_map('strval', (array) ($f['options'] ?? []))),
            ])->values()->all();
    }

    /**
     * Updates identity, IDs, legacy IDs and custom fields. Throws SisRuleException with the field message.
     *
     * @param  array<string, mixed>  $data
     */
    public static function update(Student $student, array $data, User $by): Student
    {
        Sis::assertEnabled();
        $school = School::findOrFail($student->school_id);
        $country = strtoupper((string) ($school->country ?: 'AE'));

        $idType = $data['id_type'] ?? null;
        if ($idType !== null && $idType !== '' && ! in_array($idType, CountryRules::idTypes($country), true)) {
            throw new SisRuleException(__('sis_students.error_id_type'));
        }
        // An empty number keeps the stored one. A new number must come with its type and pass the country check.
        $nationalId = isset($data['national_id']) ? strtoupper((string) preg_replace('/[\s-]+/', '', (string) $data['national_id'])) : '';
        if ($nationalId !== '') {
            if (! $idType) {
                throw new SisRuleException(__('sis_students.error_id_type'));
            }
            if (! CountryRules::validateId($country, $idType, $nationalId)) {
                throw new SisRuleException(__('sis_students.error_id_number'));
            }
        }

        $changes = [];
        foreach (self::IDENTITY as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $data[$field] === '' ? null : $data[$field];
            }
        }
        if ($nationalId !== '') {
            $changes['national_id'] = $nationalId;
        }
        if (array_key_exists('legacy_ids', $data)) {
            $changes['legacy_ids'] = array_values(array_filter(array_map('trim', (array) $data['legacy_ids'])));
        }
        if (array_key_exists('custom', $data)) {
            $allowed = collect(self::customFields($school))->pluck('key')->all();
            $changes['custom'] = collect((array) $data['custom'])->only($allowed)
                ->map(fn ($v) => $v === '' ? null : $v)->all();
        }

        return DB::transaction(function () use ($student, $changes, $by) {
            $student = Student::lockForUpdate()->findOrFail($student->id);
            $before = [];
            $after = [];
            foreach ($changes as $field => $value) {
                $old = $student->getAttribute($field);
                if ($old != $value) {
                    $before[$field] = in_array($field, ['national_id'], true) ? self::mask($old) : $old;
                    $after[$field] = in_array($field, ['national_id'], true) ? self::mask($value) : $value;
                }
            }
            if ($after === []) {
                return $student;
            }
            $student->forceFill($changes)->save();
            SisAudit::record('student.identity', $student, $before, $after, 'ui', $by);

            return $student->refresh();
        });
    }

    private static function mask(mixed $value): ?string
    {
        return $value ? '…'.substr((string) $value, -4) : null;
    }

    /**
     * A short-lived link to the photo. The token is an HMAC of the school, the student and the expiry, so it does not
     * depend on APP_URL or the host. The photo route still checks the login and SisPolicy.
     */
    public static function photoUrl(Student $student, int $minutes = 30): ?string
    {
        if (! $student->photo_path) {
            return null;
        }
        $expires = now()->addMinutes($minutes)->timestamp;

        return route('sis.students.photo', ['student' => $student->id, 'e' => $expires, 's' => self::photoSignature((int) $student->school_id, (int) $student->id, $expires)], false);
    }

    public static function photoLinkValid(Student $student, mixed $expires, mixed $signature): bool
    {
        if (! is_numeric($expires) || (int) $expires < now()->timestamp || ! is_string($signature)) {
            return false;
        }

        return hash_equals(self::photoSignature((int) $student->school_id, (int) $student->id, (int) $expires), $signature);
    }

    private static function photoSignature(int $schoolId, int $studentId, int $expires): string
    {
        return hash_hmac('sha256', "photo|{$schoolId}|{$studentId}|{$expires}", (string) config('app.key'));
    }

    /** Stores a new photo on the private disk and drops the old one. */
    public static function setPhoto(Student $student, UploadedFile $file, User $by): Student
    {
        Sis::assertEnabled();
        $disk = Storage::disk('local');
        $path = $disk->putFileAs(
            "sis/photos/{$student->school_id}/{$student->id}",
            $file,
            'photo-'.Str::random(12).'.'.($file->extension() ?: 'jpg')
        );
        $old = $student->photo_path;
        $student->forceFill(['photo_path' => $path])->save();
        if ($old && $old !== $path) {
            $disk->delete($old);
        }
        SisAudit::record('student.photo', $student, ['photo' => $old !== null], ['photo' => true], 'ui', $by);

        return $student->refresh();
    }

    /**
     * Approved documents of a student: verified documents on any of the student's applications.
     *
     * @return \Illuminate\Support\Collection<int, Document>
     */
    public static function approvedDocuments(Student $student)
    {
        return Document::with('documentType:id,name')
            ->whereIn('application_id', Application::where('student_id', $student->id)->select('id'))
            ->where('status', 'Verified')
            ->orderByDesc('updated_at')
            ->get();
    }

    /**
     * Staff upload of a document, approved on arrival. It attaches to the student's latest application.
     */
    public static function storeApprovedDocument(Student $student, UploadedFile $file, int $documentTypeId, User $by): Document
    {
        Sis::assertEnabled();
        $application = Application::where('student_id', $student->id)->latest('id')->first();
        if (! $application) {
            throw new SisRuleException(__('sis_students.error_no_application_for_document'));
        }

        $path = Storage::disk('local')->putFileAs("documents/{$student->school_id}/{$application->id}", $file, Str::random(20).'.'.($file->extension() ?: 'bin'));
        $document = Document::create([
            'application_id' => $application->id, 'document_type_id' => $documentTypeId,
            'file_name' => $file->getClientOriginalName(), 'storage_path' => $path,
            'status' => 'Verified', 'reviewed_by' => $by->id, 'version' => 1,
        ]);

        SisAudit::record('student.document', $student, null, ['document_id' => $document->id, 'document_type_id' => $documentTypeId], 'ui', $by);

        return $document;
    }

    /** Whether the viewer may open a document's file (reuses the admissions document rules). */
    public static function documentVisible(?User $user, Document $document): bool
    {
        return DocumentFiles::visibleTo($user, $document);
    }

    /**
     * The audit trail for one student, newest first.
     *
     * @return \Illuminate\Support\Collection<int, AuditLog>
     */
    public static function auditTrail(Student $student, int $limit = 200)
    {
        return AuditLog::where('subject_type', Student::class)->where('subject_id', $student->id)
            ->orderByDesc('id')->limit($limit)->get();
    }
}
