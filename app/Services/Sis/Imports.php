<?php

namespace App\Services\Sis;

use App\Models\Campus;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\Enrollment;
use App\Models\Sis\ImportBatch;
use App\Models\Sis\ImportRow;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\StudentGuardian;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Services\XlsxReader;
use App\Support\Tenant;
use App\Support\XlsxWriter;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Resumable SIS import (SIS-19). One file, one type. The steps are upload, map columns, preview, run.
 *
 * Row outcomes: pending (previewed, will be imported), ok (imported), error (the row is wrong or failed, the
 * errors say why), skipped (the same row was already imported in an earlier batch, or the user left it out),
 * duplicate (it looks like an existing child: the user chooses create or skip).
 *
 * A row's hash covers its mapped data. A re-upload of a corrected file skips every row whose hash already
 * imported, and only processes the rest. Students created here get no CRM application. Enrolments are their own type.
 *
 * Not built yet: historical results and historical attendance totals (see the import page for the note).
 */
class Imports
{
    public const TYPES = ['students', 'guardians', 'links', 'sections', 'enrollments'];

    /** Field definitions per type. aliases are header names (English and Arabic) that map to the field. */
    public static function definitions(): array
    {
        return [
            'students' => [
                'required' => ['first_name', 'last_name', 'date_of_birth', 'family_name'],
                'fields' => [
                    'student_no' => ['Student no', ['student_no', 'student number', 'student no', 'رقم الطالب']],
                    'legacy_id' => ['Legacy ID', ['legacy_id', 'legacy id', 'old id', 'الرقم القديم']],
                    'first_name' => ['First name', ['first_name', 'first name', 'الاسم الأول']],
                    'last_name' => ['Last name', ['last_name', 'last name', 'اسم العائلة']],
                    'first_name_ar' => ['First name (Arabic)', ['first_name_ar', 'arabic first name', 'الاسم الأول بالعربية']],
                    'last_name_ar' => ['Last name (Arabic)', ['last_name_ar', 'arabic last name', 'اسم العائلة بالعربية']],
                    'date_of_birth' => ['Date of birth', ['date_of_birth', 'dob', 'date of birth', 'تاريخ الميلاد']],
                    'gender' => ['Gender', ['gender', 'sex', 'الجنس']],
                    'nationality' => ['Nationality', ['nationality', 'الجنسية']],
                    'national_id' => ['National ID', ['national_id', 'national id', 'emirates id', 'الهوية الوطنية']],
                    'family_name' => ['Family name', ['family_name', 'family', 'family name', 'اسم الأسرة']],
                    'guardian_name' => ['Guardian name', ['guardian_name', 'guardian', 'guardian name', 'اسم ولي الأمر']],
                    'guardian_phone' => ['Guardian phone', ['guardian_phone', 'phone', 'guardian phone', 'هاتف ولي الأمر']],
                    'guardian_email' => ['Guardian email', ['guardian_email', 'email', 'guardian email', 'بريد ولي الأمر']],
                ],
            ],
            'guardians' => [
                'required' => ['guardian_name'],
                'fields' => [
                    'family_name' => ['Family name', ['family_name', 'family', 'family name', 'اسم الأسرة']],
                    'guardian_name' => ['Guardian name', ['guardian_name', 'guardian', 'guardian name', 'اسم ولي الأمر']],
                    'guardian_phone' => ['Phone', ['guardian_phone', 'phone', 'guardian phone', 'الهاتف']],
                    'guardian_email' => ['Email', ['guardian_email', 'email', 'البريد']],
                    'relationship' => ['Relationship', ['relationship', 'relation', 'العلاقة']],
                    'is_primary' => ['Primary (yes/no)', ['is_primary', 'primary', 'أساسي']],
                ],
            ],
            'links' => [
                'required' => ['student_no', 'guardian_phone'],
                'fields' => [
                    'student_no' => ['Student no', ['student_no', 'student number', 'رقم الطالب']],
                    'guardian_phone' => ['Guardian phone', ['guardian_phone', 'phone', 'هاتف ولي الأمر']],
                    'relationship' => ['Relationship', ['relationship', 'relation', 'العلاقة']],
                    'can_view' => ['Can view (yes/no)', ['can_view', 'view', 'يرى']],
                    'can_pickup' => ['Can pick up (yes/no)', ['can_pickup', 'pickup', 'الاستلام']],
                    'is_emergency' => ['Emergency contact (yes/no)', ['is_emergency', 'emergency', 'طوارئ']],
                    'receives_reports' => ['Receives reports (yes/no)', ['receives_reports', 'reports', 'التقارير']],
                    'restricted' => ['Restricted (yes/no)', ['restricted', 'restriction', 'مقيد']],
                ],
            ],
            'sections' => [
                'required' => ['campus', 'grade', 'academic_year', 'name'],
                'fields' => [
                    'campus' => ['Campus', ['campus', 'branch', 'الفرع']],
                    'grade' => ['Grade', ['grade', 'الصف']],
                    'academic_year' => ['Academic year', ['academic_year', 'year', 'school year', 'السنة الدراسية']],
                    'name' => ['Section name', ['section', 'section name', 'name', 'الشعبة']],
                    'max_seats' => ['Seats', ['max_seats', 'seats', 'capacity', 'المقاعد']],
                ],
            ],
            'enrollments' => [
                'required' => ['student_no', 'academic_year', 'campus', 'grade'],
                'fields' => [
                    'student_no' => ['Student no', ['student_no', 'student number', 'رقم الطالب']],
                    'academic_year' => ['Academic year', ['academic_year', 'year', 'school year', 'السنة الدراسية']],
                    'campus' => ['Campus', ['campus', 'branch', 'الفرع']],
                    'grade' => ['Grade', ['grade', 'الصف']],
                    'section' => ['Section', ['section', 'الشعبة']],
                    'starts_on' => ['Start date', ['starts_on', 'start date', 'enrolled on', 'تاريخ البداية']],
                ],
            ],
        ];
    }

    /** Template header row and one sample row for a type. */
    public static function template(string $type): array
    {
        $fields = array_keys(self::definitions()[$type]['fields']);
        $samples = [
            'students' => ['AS2600001', 'Omar', 'Khalid', '', '', '04/05/2018', 'Male', 'AE', '', 'Khalid family', 'Khalid Ali', '0501234567', 'parent@example.test'],
            'guardians' => ['Khalid family', 'Khalid Ali', '0501234567', 'parent@example.test', 'Father', 'yes'],
            'links' => ['AS2600001', '0501234567', 'Father', 'yes', 'yes', 'yes', 'yes', 'no'],
            'sections' => ['Main', 'Grade 3', '2026-2027', 'A', '24'],
            'enrollments' => ['AS2600001', '2026-2027', 'Main', 'Grade 3', 'A', '01/09/2026'],
        ];

        return ['headers' => $fields, 'sample' => $samples[$type] ?? []];
    }

    /** Stores the upload as a batch, suggests a column mapping and returns the batch. */
    public static function upload(UploadedFile $file, string $type, string $dateFormat, ?User $by): ImportBatch
    {
        Sis::assertEnabled();
        if (! in_array($type, self::TYPES, true)) {
            throw new SisRuleException(__('sis_import.error_type'));
        }

        $dir = storage_path('app/sis-imports/'.Tenant::id());
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $path = $file->move($dir, Str::uuid().'.'.strtolower($file->getClientOriginalExtension() ?: 'csv'))->getRealPath();

        [$headers] = self::parse($path);
        $batch = ImportBatch::create([
            'type' => $type, 'file_name' => Str::limit($file->getClientOriginalName(), 190, ''), 'file_path' => $path,
            'date_format' => in_array($dateFormat, ['dmy', 'mdy', 'iso'], true) ? $dateFormat : 'dmy',
            'mapping' => self::suggest($headers, $type), 'status' => 'mapped', 'created_by' => $by?->id,
        ]);

        return $batch;
    }

    /**
     * Reads the file into [headers, rows]. Rows are arrays of cell strings. Empty rows are dropped.
     *
     * @return array{0: list<string>, 1: list<list<string>>}
     */
    public static function parse(string $path): array
    {
        $csv = str_ends_with(strtolower($path), '.xlsx') ? XlsxReader::toCsv($path) : (string) file_get_contents($path);
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);

        $all = [];
        while (($row = fgetcsv($stream)) !== false) {
            if (collect($row)->every(fn ($c) => trim((string) $c) === '')) {
                continue;
            }
            $all[] = array_map(fn ($c) => trim((string) $c), $row);
        }
        fclose($stream);

        $headers = array_shift($all) ?? [];

        return [$headers, $all];
    }

    /** Auto-match of headers to fields, English and Arabic. Unmatched columns map to null (ignored). */
    public static function suggest(array $headers, string $type): array
    {
        $fields = self::definitions()[$type]['fields'];
        $map = [];
        foreach ($headers as $i => $header) {
            $norm = Str::lower(trim(preg_replace('/\s+/', ' ', (string) $header)));
            $map[(string) $i] = null;
            foreach ($fields as $key => [, $aliases]) {
                if (in_array($norm, array_map(fn ($a) => Str::lower($a), $aliases), true)) {
                    $map[(string) $i] = $key;
                    break;
                }
            }
        }

        return $map;
    }

    /** Saves a column mapping. Every required field must be mapped to some column. */
    public static function saveMapping(ImportBatch $batch, array $mapping): ImportBatch
    {
        $fields = array_values(array_filter($mapping));
        $missing = collect(self::definitions()[$batch->type]['required'])->diff($fields)->values();
        if ($missing->isNotEmpty()) {
            throw new SisRuleException(__('sis_import.error_required_unmapped', ['fields' => $missing->implode(', ')]));
        }

        $batch->forceFill(['mapping' => array_map(fn ($v) => $v ?: null, $mapping), 'status' => 'mapped'])->save();

        return $batch->refresh();
    }

    /**
     * Validates every row against the mapping and works out each row's outcome. Replaces the previous preview of
     * this batch. Nothing is written to the school's records here.
     */
    public static function preview(ImportBatch $batch): ImportBatch
    {
        Sis::assertEnabled();
        [, $rows] = self::parse($batch->file_path);

        DB::transaction(function () use ($batch, $rows) {
            ImportRow::where('batch_id', $batch->id)->delete();

            foreach ($rows as $i => $cells) {
                $number = $i + 2; // header is row 1
                $data = self::normalise($batch, self::mapRow($batch, $cells));
                $errors = self::validate($batch, $data);
                $hash = hash('sha256', $batch->type.'|'.json_encode(self::ksortRecursive($data)));
                $candidates = [];
                $status = 'pending';

                if ($errors) {
                    $status = 'error';
                } elseif (self::importedBefore($batch, $hash)) {
                    $status = 'skipped';
                } elseif ($batch->type === 'students') {
                    $candidates = self::studentCandidates($data);
                    if ($candidates) {
                        $status = 'duplicate';
                    }
                }

                ImportRow::create([
                    'school_id' => $batch->school_id, 'batch_id' => $batch->id, 'row_number' => $number,
                    'row_hash' => $hash, 'status' => $status, 'data' => $data, 'candidates' => $candidates,
                    'errors' => $errors ?: null,
                ]);
            }

            $batch->forceFill(['status' => 'previewed', 'row_count' => count($rows)])->save();
        });

        return $batch->refresh();
    }

    /** A duplicate row gets a choice: create (import it anyway) or skip. Default is skip. */
    public static function choose(ImportRow $row, string $choice): ImportRow
    {
        if ($row->status !== 'duplicate' || ! in_array($choice, ['create', 'skip'], true)) {
            throw new SisRuleException(__('sis_import.error_choice'));
        }
        $row->forceFill(['choice' => $choice])->save();

        return $row->refresh();
    }

    /**
     * Imports the batch: rows marked pending, duplicates chosen as create, and rows in error (retried after a fix to the
     * data or a re-upload). Each row runs in its own transaction, so one bad row never undoes the others.
     */
    public static function run(ImportBatch $batch, ?User $by = null): ImportBatch
    {
        Sis::assertEnabled();
        $batch->forceFill(['status' => 'importing'])->save();

        $batch->rows()->where(function ($q) {
            $q->whereIn('status', ['pending', 'error'])->orWhere(fn ($d) => $d->where('status', 'duplicate')->where('choice', 'create'));
        })->get()->each(fn (ImportRow $row) => self::runRow($batch, $row));

        $totals = $batch->rows()->reorder()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        $batch->forceFill([
            'status' => $totals->get('error', 0) > 0 ? 'failed' : 'done',
            'totals' => ['ok' => $totals->get('ok', 0), 'error' => $totals->get('error', 0), 'skipped' => $totals->get('skipped', 0), 'duplicate' => $totals->get('duplicate', 0), 'pending' => $totals->get('pending', 0)],
            'finished_at' => now(),
        ])->save();

        SisAudit::record('import.run', $batch, null, ['type' => $batch->type, 'totals' => $batch->totals], 'import', $by);

        return $batch->refresh();
    }

    private static function runRow(ImportBatch $batch, ImportRow $row): void
    {
        try {
            $errors = self::validate($batch, $row->data ?? []);
            if ($errors) {
                $row->forceFill(['status' => 'error', 'errors' => $errors])->save();

                return;
            }
            $created = DB::transaction(fn () => self::create($batch, $row->data));
            $row->forceFill(['status' => 'ok', 'created_ids' => $created, 'errors' => null])->save();
        } catch (Throwable $e) {
            $row->forceFill(['status' => 'error', 'errors' => [['field' => 'row', 'message' => Str::limit($e->getMessage(), 300)]]])->save();
        }
    }

    /** Creates the records for one row. Returns the ids created (or found) for the result download. */
    private static function create(ImportBatch $batch, array $data): array
    {
        return match ($batch->type) {
            'students' => self::createStudent($data),
            'guardians' => self::createGuardian($data),
            'links' => self::createLink($data),
            'sections' => self::createSection($data, $batch),
            'enrollments' => self::createEnrollment($data),
        };
    }

    private static function createStudent(array $data): array
    {
        $school = Tenant::school();
        $family = self::familyFor($data);
        $guardianId = null;
        if (! empty($data['guardian_name'])) {
            $guardian = self::guardianFor($family, $data);
            $guardianId = $guardian->id;
        }

        $student = Student::create([
            'family_id' => $family->id,
            'student_no' => $data['student_no'] ?? StudentNumbers::next($school),
            'first_name' => $data['first_name'], 'last_name' => $data['last_name'],
            'first_name_ar' => $data['first_name_ar'] ?? null, 'last_name_ar' => $data['last_name_ar'] ?? null,
            'date_of_birth' => $data['date_of_birth'], 'gender' => $data['gender'] ?? null,
            'nationality' => $data['nationality'] ?? null, 'national_id' => $data['national_id'] ?? null,
            'legacy_ids' => isset($data['legacy_id']) ? [$data['legacy_id']] : null,
            'sis_status' => 'active', 'is_demo' => false,
        ]);
        Students::linkGuardians($student);

        return array_filter(['student' => $student->id, 'family' => $family->id, 'guardian' => $guardianId]);
    }

    private static function createGuardian(array $data): array
    {
        $family = self::familyFor(['family_name' => $data['family_name'] ?? $data['guardian_name'], 'guardian_phone' => $data['guardian_phone'] ?? null, 'guardian_email' => $data['guardian_email'] ?? null]);
        $guardian = self::guardianFor($family, $data);

        return ['family' => $family->id, 'guardian' => $guardian->id];
    }

    private static function createLink(array $data): array
    {
        $student = self::findStudent($data['student_no']);
        $guardian = Guardian::where('family_id', $student->family_id)
            ->where(fn ($q) => $q->where('phone', $data['guardian_phone'])->orWhere('email', $data['guardian_email'] ?? '~'))
            ->first();
        if (! $guardian) {
            throw new SisRuleException(__('sis_import.error_no_guardian'));
        }

        $link = StudentGuardian::updateOrCreate(
            ['student_id' => $student->id, 'guardian_id' => $guardian->id],
            [
                'school_id' => $student->school_id,
                'relationship' => $data['relationship'] ?? ($guardian->relationship ?: 'Parent'),
                'can_view' => self::bool($data['can_view'] ?? 'yes', true),
                'can_pickup' => self::bool($data['can_pickup'] ?? 'yes', true),
                'is_emergency' => self::bool($data['is_emergency'] ?? 'no', false),
                'receives_reports' => self::bool($data['receives_reports'] ?? 'yes', true),
                'restricted' => self::bool($data['restricted'] ?? 'no', false),
                'priority' => 1,
            ]
        );

        return ['student' => $student->id, 'guardian' => $guardian->id, 'link' => $link->id];
    }

    private static function createSection(array $data, ImportBatch $batch): array
    {
        $year = self::yearFor($data['academic_year']);
        $campus = self::campusFor($data['campus']);
        $grade = self::gradeFor($data['grade']);

        $section = Section::firstOrCreate(
            ['campus_id' => $campus->id, 'grade_id' => $grade->id, 'academic_year_id' => $year->id, 'name' => $data['name']],
            ['academic_year' => (int) $year->starts_on->year, 'max_seats' => (int) ($data['max_seats'] ?? 24), 'enrolled' => 0]
        );

        return ['section' => $section->id, 'year' => $year->id];
    }

    private static function createEnrollment(array $data): array
    {
        $student = self::findStudent($data['student_no']);
        $year = self::yearFor($data['academic_year']);
        $campus = self::campusFor($data['campus']);
        $grade = self::gradeFor($data['grade']);
        $startsOn = $data['starts_on'] ?? $year->starts_on->toDateString();

        $enrollment = Enrollment::firstOrCreate(
            ['student_id' => $student->id, 'academic_year_id' => $year->id],
            [
                'school_id' => $student->school_id, 'campus_id' => $campus->id, 'grade_id' => $grade->id,
                'status' => 'active', 'starts_on' => $startsOn, 'source' => 'import', 'is_demo' => false,
            ]
        );

        $ids = ['student' => $student->id, 'enrollment' => $enrollment->id];
        if (! empty($data['section'])) {
            $section = Section::where('campus_id', $campus->id)->where('grade_id', $grade->id)
                ->where('academic_year_id', $year->id)->where('name', $data['section'])->first();
            if (! $section) {
                throw new SisRuleException(__('sis_import.error_not_found', ['what' => __('sis_import.what_section'), 'value' => $data['section']]));
            }
            $placement = SectionPlacement::firstOrCreate(
                ['enrollment_id' => $enrollment->id, 'section_id' => $section->id],
                ['school_id' => $student->school_id, 'student_id' => $student->id, 'starts_on' => $startsOn]
            );
            $ids['placement'] = $placement->id;
        }

        return $ids;
    }

    /** Dates are written as ISO once they parse, so the row hash does not depend on the file's date style. */
    private static function normalise(ImportBatch $batch, array $data): array
    {
        foreach (['date_of_birth', 'starts_on'] as $field) {
            if (! empty($data[$field])) {
                try {
                    $data[$field] = self::date($data[$field], $batch->date_format)->toDateString();
                } catch (\InvalidArgumentException) {
                    // Left as typed; validate() reports it.
                }
            }
        }

        return $data;
    }

    /** Errors for one mapped row. Empty when the row can be imported. */
    private static function validate(ImportBatch $batch, array $data): array
    {
        $errors = [];
        $def = self::definitions()[$batch->type];
        foreach ($def['required'] as $field) {
            if (blank($data[$field] ?? null)) {
                $errors[] = ['field' => $field, 'message' => __('sis_import.error_required', ['field' => $def['fields'][$field][0]])];
            }
        }
        foreach (['date_of_birth', 'starts_on'] as $dateField) {
            if (! empty($data[$dateField])) {
                try {
                    self::date($data[$dateField], 'iso');
                } catch (\InvalidArgumentException) {
                    $errors[] = ['field' => $dateField, 'message' => __('sis_import.error_date', ['field' => $def['fields'][$dateField][0], 'value' => $data[$dateField]])];
                }
            }
        }

        return $errors;
    }

    /** Maps one file row to field => value. Dates are normalised later in validate(). */
    private static function mapRow(ImportBatch $batch, array $cells): array
    {
        $data = [];
        foreach ($batch->mapping ?? [] as $col => $field) {
            if ($field !== null && array_key_exists((int) $col, $cells) && trim((string) $cells[(int) $col]) !== '') {
                $data[$field] = trim((string) $cells[(int) $col]);
            }
        }

        return $data;
    }

    /** Students already in this school that look like the incoming child. */
    private static function studentCandidates(array $data): array
    {
        $out = [];
        if (! empty($data['student_no'])) {
            $out = Student::where('student_no', $data['student_no'])->get(['id', 'student_no', 'first_name', 'last_name', 'date_of_birth'])->all();
        }
        $dob = $data['date_of_birth'];
        $name = Str::lower(preg_replace('/\s+/', '', ($data['first_name'] ?? '').($data['last_name'] ?? '')));
        Student::where('date_of_birth', $dob)->get()->each(function (Student $s) use (&$out, $name, $data) {
            $same = Str::lower(preg_replace('/\s+/', '', $s->first_name.$s->last_name)) === $name;
            $sameId = ! empty($data['national_id']) && $s->national_id === $data['national_id'];
            if (($same || $sameId) && ! collect($out)->contains(fn ($x) => $x->id === $s->id)) {
                $out[] = $s;
            }
        });

        return collect($out)->map(fn ($s) => [
            'studentId' => $s->id, 'studentNo' => $s->student_no, 'name' => $s->fullName(), 'dob' => $s->date_of_birth?->toDateString(),
        ])->values()->all();
    }

    /** True when the same mapped row was imported successfully in any batch of this school. */
    private static function importedBefore(ImportBatch $batch, string $hash): bool
    {
        return ImportRow::where('row_hash', $hash)->where('status', 'ok')
            ->whereIn('batch_id', ImportBatch::where('type', $batch->type)->select('id'))->exists();
    }

    private static function familyFor(array $data): Family
    {
        $query = Family::query();
        if (! empty($data['guardian_phone'])) {
            $family = (clone $query)->where('primary_phone', $data['guardian_phone'])->first();
            if ($family) {
                return $family;
            }
        }
        if (! empty($data['guardian_email'])) {
            $family = (clone $query)->where('primary_email', $data['guardian_email'])->first();
            if ($family) {
                return $family;
            }
        }

        return Family::create([
            'name' => $data['family_name'] ?? ($data['guardian_name'] ?? 'Family'),
            'primary_phone' => $data['guardian_phone'] ?? null,
            'primary_email' => $data['guardian_email'] ?? null,
        ]);
    }

    private static function guardianFor(Family $family, array $data): Guardian
    {
        $existing = Guardian::where('family_id', $family->id)
            ->where(fn ($q) => $q->where('name', $data['guardian_name'])->orWhere('phone', $data['guardian_phone'] ?? '~'))
            ->first();
        if ($existing) {
            return $existing;
        }

        return Guardian::create([
            'family_id' => $family->id, 'name' => $data['guardian_name'],
            'relationship' => $data['relationship'] ?? 'Parent', 'phone' => $data['guardian_phone'] ?? null,
            'email' => $data['guardian_email'] ?? null,
            'is_primary' => ! Guardian::where('family_id', $family->id)->exists() || self::bool($data['is_primary'] ?? 'no', false),
            'can_view' => true,
        ]);
    }

    private static function findStudent(string $studentNo): Student
    {
        $student = Student::where('student_no', $studentNo)->first()
            ?? Student::where('legacy_ids', 'like', '%"'.addslashes($studentNo).'"%')->first();
        if (! $student) {
            throw new SisRuleException(__('sis_import.error_not_found', ['what' => __('sis_import.what_student'), 'value' => $studentNo]));
        }

        return $student;
    }

    private static function yearFor(string $name): AcademicYear
    {
        return AcademicYear::where('name', $name)->first()
            ?? throw new SisRuleException(__('sis_import.error_not_found', ['what' => __('sis_import.what_year'), 'value' => $name]));
    }

    private static function campusFor(string $name): Campus
    {
        return Campus::where('name', $name)->first()
            ?? throw new SisRuleException(__('sis_import.error_not_found', ['what' => __('sis_import.what_campus'), 'value' => $name]));
    }

    private static function gradeFor(string $name): Grade
    {
        return Grade::where('name', $name)->first()
            ?? throw new SisRuleException(__('sis_import.error_not_found', ['what' => __('sis_import.what_grade'), 'value' => $name]));
    }

    /** Parses a date typed in the batch's format. Throws when the text is not a real date (31/02/2018 is not). */
    private static function date(string $value, string $format): Carbon
    {
        if (! preg_match('/^(\d{1,4})[\/-](\d{1,2})[\/-](\d{1,4})$/', trim($value), $m)) {
            throw new \InvalidArgumentException("Not a date: {$value}");
        }
        [$a, $b, $c] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        [$y, $mo, $d] = match (true) {
            $format === 'iso' || $a > 31 => [$a, $b, $c],
            $format === 'mdy' => [$c, $a, $b],
            default => [$c, $b, $a],
        };
        if (! checkdate($mo, $d, $y)) {
            throw new \InvalidArgumentException("Not a date: {$value}");
        }

        return Carbon::create($y, $mo, $d)->startOfDay();
    }

    private static function bool(string $value, bool $default): bool
    {
        $v = Str::lower(trim($value));
        if (in_array($v, ['yes', 'y', '1', 'true', 'نعم'], true)) {
            return true;
        }
        if (in_array($v, ['no', 'n', '0', 'false', 'لا'], true)) {
            return false;
        }

        return $default;
    }

    private static function ksortRecursive(array $data): array
    {
        ksort($data);

        return $data;
    }

    /** Results as rows for the download: row, result, created ids, errors. */
    public static function resultRows(ImportBatch $batch): array
    {
        return $batch->rows()->get()->map(fn (ImportRow $r) => [
            $r->row_number, $r->status, json_encode($r->created_ids ?? []), collect($r->errors ?? [])->pluck('message')->implode('; '),
        ])->all();
    }

    /** A blank template with one sample row, as xlsx bytes or CSV text. */
    public static function templateFile(string $type, string $format): array
    {
        $t = self::template($type);
        if ($format === 'csv') {
            $stream = fopen('php://temp', 'r+');
            fputcsv($stream, $t['headers']);
            fputcsv($stream, $t['sample']);
            rewind($stream);
            $body = stream_get_contents($stream);
            fclose($stream);

            return ['body' => $body, 'mime' => 'text/csv; charset=UTF-8', 'name' => "sis-{$type}-template.csv"];
        }

        $xlsx = XlsxWriter::make($t['headers'], [$t['sample']], ucfirst($type));

        return ['body' => $xlsx, 'mime' => XlsxWriter::MIME, 'name' => "sis-{$type}-template.xlsx"];
    }
}
