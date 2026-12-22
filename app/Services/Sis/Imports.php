<?php

namespace App\Services\Sis;

use App\Models\Campus;
use App\Models\Family;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\Sis\AttendanceCode;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\AttendanceRegister;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\TermResult;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
 * A finished batch can be undone: only what the batch newly created (created_ids._new) is removed, and only when
 * nothing else refers to it.
 */
class Imports
{
    public const TYPES = ['students', 'guardians', 'links', 'sections', 'enrollments', 'results', 'attendance'];

    /** Field definitions per type. aliases are header names (English and Arabic) that map to the field. */
    public static function definitions(): array
    {
        return [
            'students' => [
                'required' => ['first_name', 'last_name', 'date_of_birth', 'family_name'],
                'fields' => [
                    'student_no' => [__('ui.import_fields.student_no'), ['student_no', 'student number', 'student no', 'رقم الطالب']],
                    'legacy_id' => [__('ui.import_fields.legacy_id'), ['legacy_id', 'legacy id', 'old id', 'الرقم القديم']],
                    'first_name' => [__('ui.import_fields.first_name'), ['first_name', 'first name', 'الاسم الأول']],
                    'last_name' => [__('ui.import_fields.last_name'), ['last_name', 'last name', 'اسم العائلة']],
                    'first_name_ar' => [__('ui.import_fields.first_name_arabic'), ['first_name_ar', 'arabic first name', 'الاسم الأول بالعربية']],
                    'last_name_ar' => [__('ui.import_fields.last_name_arabic'), ['last_name_ar', 'arabic last name', 'اسم العائلة بالعربية']],
                    'date_of_birth' => [__('ui.import_fields.date_of_birth'), ['date_of_birth', 'dob', 'date of birth', 'تاريخ الميلاد']],
                    'gender' => [__('ui.import_fields.gender'), ['gender', 'sex', 'الجنس']],
                    'nationality' => [__('ui.import_fields.nationality'), ['nationality', 'الجنسية']],
                    'national_id' => [__('ui.import_fields.national_id'), ['national_id', 'national id', 'emirates id', 'الهوية الوطنية']],
                    'family_name' => [__('ui.import_fields.family_name'), ['family_name', 'family', 'family name', 'اسم الأسرة']],
                    'guardian_name' => [__('ui.import_fields.guardian_name'), ['guardian_name', 'guardian', 'guardian name', 'اسم ولي الأمر']],
                    'guardian_phone' => [__('ui.import_fields.guardian_phone'), ['guardian_phone', 'phone', 'guardian phone', 'هاتف ولي الأمر']],
                    'guardian_email' => [__('ui.import_fields.guardian_email'), ['guardian_email', 'email', 'guardian email', 'بريد ولي الأمر']],
                ],
            ],
            'guardians' => [
                'required' => ['guardian_name'],
                'fields' => [
                    'family_name' => [__('ui.import_fields.family_name'), ['family_name', 'family', 'family name', 'اسم الأسرة']],
                    'guardian_name' => [__('ui.import_fields.guardian_name'), ['guardian_name', 'guardian', 'guardian name', 'اسم ولي الأمر']],
                    'guardian_phone' => [__('ui.import_fields.phone'), ['guardian_phone', 'phone', 'guardian phone', 'الهاتف']],
                    'guardian_email' => [__('ui.import_fields.email'), ['guardian_email', 'email', 'البريد']],
                    'relationship' => [__('ui.import_fields.relationship'), ['relationship', 'relation', 'العلاقة']],
                    'is_primary' => [__('ui.import_fields.primary_yes_no'), ['is_primary', 'primary', 'أساسي']],
                ],
            ],
            'links' => [
                'required' => ['student_no', 'guardian_phone'],
                'fields' => [
                    'student_no' => [__('ui.import_fields.student_no'), ['student_no', 'student number', 'رقم الطالب']],
                    'guardian_phone' => [__('ui.import_fields.guardian_phone'), ['guardian_phone', 'phone', 'هاتف ولي الأمر']],
                    'relationship' => [__('ui.import_fields.relationship'), ['relationship', 'relation', 'العلاقة']],
                    'can_view' => [__('ui.import_fields.can_view_yes_no'), ['can_view', 'view', 'يرى']],
                    'can_pickup' => [__('ui.import_fields.can_pick_up_yes_no'), ['can_pickup', 'pickup', 'الاستلام']],
                    'is_emergency' => [__('ui.import_fields.emergency_contact_yes_no'), ['is_emergency', 'emergency', 'طوارئ']],
                    'receives_reports' => [__('ui.import_fields.receives_reports_yes_no'), ['receives_reports', 'reports', 'التقارير']],
                    'restricted' => [__('ui.import_fields.restricted_yes_no'), ['restricted', 'restriction', 'مقيد']],
                ],
            ],
            'sections' => [
                'required' => ['campus', 'grade', 'academic_year', 'name'],
                'fields' => [
                    'campus' => [__('ui.import_fields.campus'), ['campus', 'branch', 'الفرع']],
                    'grade' => [__('ui.import_fields.grade'), ['grade', 'الصف']],
                    'academic_year' => [__('ui.import_fields.academic_year'), ['academic_year', 'year', 'school year', 'السنة الدراسية']],
                    'name' => [__('ui.import_fields.section_name'), ['section', 'section name', 'name', 'الشعبة']],
                    'max_seats' => [__('ui.import_fields.seats'), ['max_seats', 'seats', 'capacity', 'المقاعد']],
                ],
            ],
            'results' => [
                'required' => ['student_no', 'academic_year', 'class_group', 'grading_period'],
                'fields' => [
                    'student_no' => [__('ui.import_fields.student_no'), ['student_no', 'student number', 'رقم الطالب']],
                    'academic_year' => [__('ui.import_fields.academic_year'), ['academic_year', 'year', 'school year', 'السنة الدراسية']],
                    'class_group' => [__('ui.import_fields.class_group'), ['class_group', 'class group', 'class', 'المجموعة']],
                    'grading_period' => [__('ui.import_fields.grading_period'), ['grading_period', 'grading period', 'period', 'فترة التقييم']],
                    'percent' => [__('ui.import_fields.percent'), ['percent', 'mark', 'score', 'النسبة']],
                    'band' => [__('ui.import_fields.band'), ['band', 'grade letter', 'التقدير']],
                    'points' => [__('ui.import_fields.points'), ['points', 'gpa points', 'النقاط']],
                ],
            ],
            'attendance' => [
                'required' => ['student_no', 'date', 'code'],
                'fields' => [
                    'student_no' => [__('ui.import_fields.student_no'), ['student_no', 'student number', 'رقم الطالب']],
                    'date' => [__('ui.import_fields.date'), ['date', 'attendance date', 'التاريخ']],
                    'code' => [__('ui.import_fields.code'), ['code', 'attendance code', 'الرمز']],
                    'session' => [__('ui.import_fields.session'), ['session', 'الفترة']],
                ],
            ],
            'enrollments' => [
                'required' => ['student_no', 'academic_year', 'campus', 'grade'],
                'fields' => [
                    'student_no' => [__('ui.import_fields.student_no'), ['student_no', 'student number', 'رقم الطالب']],
                    'academic_year' => [__('ui.import_fields.academic_year'), ['academic_year', 'year', 'school year', 'السنة الدراسية']],
                    'campus' => [__('ui.import_fields.campus'), ['campus', 'branch', 'الفرع']],
                    'grade' => [__('ui.import_fields.grade'), ['grade', 'الصف']],
                    'section' => [__('ui.import_fields.section'), ['section', 'الشعبة']],
                    'starts_on' => [__('ui.import_fields.start_date'), ['starts_on', 'start date', 'enrolled on', 'تاريخ البداية']],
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
            'results' => ['AS2600001', '2025-2026', 'Maths 3A', 'Term 1', '82', 'B', ''],
            'attendance' => ['AS2600001', '01/09/2026', 'P', ''],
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
        })->get()->each(fn (ImportRow $row) => self::runRow($batch, $row, $by));

        $totals = $batch->rows()->reorder()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        $batch->forceFill([
            'status' => $totals->get('error', 0) > 0 ? 'failed' : 'done',
            'totals' => ['ok' => $totals->get('ok', 0), 'error' => $totals->get('error', 0), 'skipped' => $totals->get('skipped', 0), 'duplicate' => $totals->get('duplicate', 0), 'pending' => $totals->get('pending', 0)],
            'finished_at' => now(),
        ])->save();

        SisAudit::record('import.run', $batch, null, ['type' => $batch->type, 'totals' => $batch->totals], 'import', $by);

        return $batch->refresh();
    }

    private static function runRow(ImportBatch $batch, ImportRow $row, ?User $by): void
    {
        try {
            $errors = self::validate($batch, $row->data ?? []);
            if ($errors) {
                $row->forceFill(['status' => 'error', 'errors' => $errors])->save();

                return;
            }
            $created = DB::transaction(fn () => self::create($batch, $row->data, $by));
            $row->forceFill(['status' => 'ok', 'created_ids' => $created, 'errors' => null])->save();
        } catch (SisRuleException $e) {
            $row->forceFill(['status' => 'error', 'errors' => [['field' => 'row', 'message' => Str::limit($e->getMessage(), 300)]]])->save();
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('sis.import.row_failed', ['batch' => $row->batch_id, 'row' => $row->id, 'error' => $e->getMessage()]);
            $row->forceFill(['status' => 'error', 'errors' => [['field' => 'row', 'message' => __('sis_import.error_unexpected')]]])->save();
        }
    }

    /** Creates the records for one row. Returns the ids created (or found) for the result download. */
    private static function create(ImportBatch $batch, array $data, ?User $by): array
    {
        return match ($batch->type) {
            'students' => self::createStudent($data),
            'guardians' => self::createGuardian($data),
            'links' => self::createLink($data),
            'sections' => self::createSection($data, $batch),
            'enrollments' => self::createEnrollment($data),
            'results' => self::createResult($data, $batch),
            'attendance' => self::createAttendance($data, $by),
        };
    }

    private static function createStudent(array $data): array
    {
        $school = Tenant::school();
        $family = self::familyFor($data);
        $guardianId = null;
        $new = ['student'];
        if ($family->wasRecentlyCreated) {
            $new[] = 'family';
        }
        if (! empty($data['guardian_name'])) {
            $guardian = self::guardianFor($family, $data);
            $guardianId = $guardian->id;
            if ($guardian->wasRecentlyCreated) {
                $new[] = 'guardian';
            }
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
        $links = StudentGuardian::where('student_id', $student->id)->pluck('id')->all();
        if ($links) {
            $new[] = 'links';
        }

        return array_filter(['student' => $student->id, 'family' => $family->id, 'guardian' => $guardianId, 'links' => $links]) + ['_new' => $new];
    }

    private static function createGuardian(array $data): array
    {
        $family = self::familyFor(['family_name' => $data['family_name'] ?? $data['guardian_name'], 'guardian_phone' => $data['guardian_phone'] ?? null, 'guardian_email' => $data['guardian_email'] ?? null]);
        $guardian = self::guardianFor($family, $data);

        $new = array_keys(array_filter(['family' => $family->wasRecentlyCreated, 'guardian' => $guardian->wasRecentlyCreated]));

        return ['family' => $family->id, 'guardian' => $guardian->id, '_new' => $new];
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

        return ['student' => $student->id, 'guardian' => $guardian->id, 'link' => $link->id, '_new' => $link->wasRecentlyCreated ? ['link'] : []];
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

        return ['section' => $section->id, 'year' => $year->id, '_new' => $section->wasRecentlyCreated ? ['section'] : []];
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

        $ids = ['student' => $student->id, 'enrollment' => $enrollment->id, '_new' => $enrollment->wasRecentlyCreated ? ['enrollment'] : []];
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
            if ($placement->wasRecentlyCreated) {
                $ids['_new'][] = 'placement';
            }
        }

        return $ids;
    }

    /** Dates are written as ISO once they parse, so the row hash does not depend on the file's date style. */
    private static function normalise(ImportBatch $batch, array $data): array
    {
        foreach (['date_of_birth', 'starts_on', 'date'] as $field) {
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
        foreach (['date_of_birth', 'starts_on', 'date'] as $dateField) {
            if (! empty($data[$dateField])) {
                try {
                    self::date($data[$dateField], 'iso');
                } catch (\InvalidArgumentException) {
                    $errors[] = ['field' => $dateField, 'message' => __('sis_import.error_date', ['field' => $def['fields'][$dateField][0], 'value' => $data[$dateField]])];
                }
            }
        }

        if ($batch->type === 'results' && blank($data['percent'] ?? null) && blank($data['band'] ?? null)) {
            $errors[] = ['field' => 'percent', 'message' => __('sis_import.error_required', ['field' => $def['fields']['percent'][0]])];
        }
        foreach (['percent', 'points'] as $number) {
            if ($batch->type === 'results' && filled($data[$number] ?? null) && (! is_numeric($data[$number]) || $data[$number] < 0 || $data[$number] > 999)) {
                $errors[] = ['field' => $number, 'message' => __('sis_import.error_number', ['field' => $def['fields'][$number][0]])];
            }
        }

        return $errors;
    }

    private static function createResult(array $data, ImportBatch $batch): array
    {
        $student = self::findStudent($data['student_no']);
        $year = self::yearFor($data['academic_year']);
        $period = GradingPeriod::where('name', $data['grading_period'])->whereHas('term', fn ($q) => $q->where('academic_year_id', $year->id))->first()
            ?? throw new SisRuleException(__('sis_import.error_not_found', ['what' => __('sis_import.what_grading_period'), 'value' => $data['grading_period']]));
        $group = ClassGroup::where('academic_year_id', $year->id)->where('name', $data['class_group'])->first()
            ?? throw new SisRuleException(__('sis_import.error_not_found', ['what' => __('sis_import.what_class_group'), 'value' => $data['class_group']]));
        if (TermResult::where(['student_id' => $student->id, 'class_group_id' => $group->id, 'grading_period_id' => $period->id])->exists()) {
            throw new SisRuleException(__('sis_import.error_result_exists'));
        }
        $result = TermResult::create([
            'student_id' => $student->id, 'class_group_id' => $group->id, 'grading_period_id' => $period->id,
            'percent' => $data['percent'] ?? null, 'band' => $data['band'] ?? null, 'points' => $data['points'] ?? null,
            'rule_version' => 'import:'.$batch->id, 'computed_at' => now(), 'is_demo' => false,
        ]);

        return ['student' => $student->id, 'term_result' => $result->id, '_new' => ['term_result']];
    }

    private static function createAttendance(array $data, ?User $by): array
    {
        $student = self::findStudent($data['student_no']);
        $date = Carbon::parse($data['date'])->startOfDay();
        $iso = $date->toDateString();
        if ($iso > Carbon::now(AttendanceSchemes::timezone())->toDateString()) {
            throw new SisRuleException(__('sis_import.error_future_date'));
        }
        $placement = SectionPlacement::onDate($iso)->where('student_id', $student->id)->first()
            ?? throw new SisRuleException(__('sis_import.error_no_section_on_date'));
        $section = Section::findOrFail($placement->section_id);
        if (! SchoolCalendar::isSchoolDay($iso, $section->campus_id)) {
            throw new SisRuleException(__('sis_import.error_not_school_day'));
        }
        $sessions = AttendanceSchemes::sessionsFor(AttendanceSchemes::forCampus($section->campus_id));
        $session = strtolower($data['session'] ?? ($sessions[0] ?? 'day'));
        if (! in_array($session, $sessions, true)) {
            throw new SisRuleException(__('sis_import.error_session'));
        }
        AttendanceCodes::forSchool($section->school_id);
        $code = AttendanceCode::where('code', strtoupper($data['code']))->first()
            ?? throw new SisRuleException(__('sis_import.error_unknown_code'));

        $keys = ['section_id' => $section->id, 'class_group_id' => null, 'date' => $iso, 'session' => $session];
        $register = AttendanceRegister::where('section_id', $section->id)->whereDate('date', $iso)->where('session', $session)->first()
            ?? AttendanceRegister::create($keys + ['school_id' => Tenant::id(), 'status' => 'submitted', 'submitted_at' => now(), 'taken_by' => $by?->id]);
        if (AttendanceMark::where('register_id', $register->id)->where('student_id', $student->id)->exists()) {
            throw new SisRuleException(__('sis_import.error_already_marked'));
        }
        $mark = AttendanceMark::create(['school_id' => Tenant::id(), 'register_id' => $register->id, 'student_id' => $student->id, 'code_id' => $code->id]);

        $new = ['attendance_mark'];
        if ($register->wasRecentlyCreated) {
            $new[] = 'register';
        }

        return ['student' => $student->id, 'register' => $register->id, 'attendance_mark' => $mark->id, '_new' => $new];
    }

    /** Created ids as users see them, without the bookkeeping keys. */
    public static function publicIds(?array $ids): array
    {
        return Arr::except($ids ?? [], ['_new', 'links']);
    }

    /** Can this batch be undone? */
    public static function canUndo(ImportBatch $batch): bool
    {
        return in_array($batch->status, ['done', 'failed'], true) && ! $batch->undone_at
            && ImportRow::where('batch_id', $batch->id)->where('status', 'ok')->whereNotNull('created_ids->_new')->exists();
    }

    /** @return array{undone: int, blocked: int} */
    public static function undo(ImportBatch $batch, User $by): array
    {
        Sis::assertEnabled();
        if (! in_array($batch->status, ['done', 'failed'], true) || $batch->undone_at) {
            throw new SisRuleException(__('sis_import.error_undo_order'));
        }
        $later = ImportBatch::where('type', $batch->type)->where('id', '>', $batch->id)->whereNull('undone_at')->whereIn('status', ['done', 'failed', 'queued', 'importing'])->exists();
        if ($later) {
            throw new SisRuleException(__('sis_import.error_undo_order'));
        }

        $undone = 0;
        $blocked = 0;
        $rows = ImportRow::where('batch_id', $batch->id)->where('status', 'ok')->orderByDesc('row_number')->get()
            ->filter(fn (ImportRow $r) => ! empty($r->created_ids['_new']));

        foreach ($rows as $row) {
            try {
                DB::transaction(fn () => self::undoRow($row->created_ids));
                $row->forceFill(['status' => 'undone', 'errors' => null])->save();
                $undone++;
            } catch (Throwable) {
                $row->forceFill(['errors' => [['field' => 'undo', 'message' => __('sis_import.error_undo_blocked')]]])->save();
                $blocked++;
            }
        }

        $old = $batch->status;
        $batch->forceFill(['status' => 'undone', 'undone_at' => now(), 'undone_by' => $by->id])->save();
        SisAudit::record('import.undo', $batch, ['status' => $old], ['status' => 'undone', 'undone' => $undone, 'blocked' => $blocked], 'ui', $by);

        return ['undone' => $undone, 'blocked' => $blocked];
    }

    /** Deletes only what the row newly created, children first. Throws to roll the whole row back. */
    private static function undoRow(array $ids): void
    {
        $tables = [
            'attendance_mark' => 'sis_attendance_marks', 'register' => 'sis_attendance_registers', 'term_result' => 'sis_term_results',
            'placement' => 'sis_section_placements', 'enrollment' => 'sis_enrollments', 'link' => 'sis_student_guardian',
            'links' => 'sis_student_guardian', 'student' => 'students', 'guardian' => 'guardians', 'family' => 'families', 'section' => 'sections',
        ];
        $guarded = ['students', 'guardians', 'families', 'sections', 'sis_enrollments'];

        foreach ($tables as $key => $table) {
            if (! in_array($key, $ids['_new'], true)) {
                continue;
            }
            foreach ((array) ($ids[$key] ?? []) as $id) {
                if ($key === 'register' && DB::table('sis_attendance_marks')->where('register_id', $id)->exists()) {
                    continue;
                }
                if (in_array($table, $guarded, true) && self::referenced($table, (int) $id)) {
                    throw new SisRuleException(__('sis_import.error_undo_blocked'));
                }
                DB::table($table)->where('school_id', Tenant::id())->where('id', $id)->delete();
            }
        }
    }

    /** Does any row in any table still point at this record through a foreign key? */
    private static function referenced(string $table, int $id): bool
    {
        static $keys = [];
        if (! isset($keys[$table])) {
            $keys[$table] = [];
            foreach (Schema::getTables() as $other) {
                foreach (Schema::getForeignKeys($other['name']) as $fk) {
                    if ($fk['foreign_table'] === $table && count($fk['columns']) === 1) {
                        $keys[$table][] = [$other['name'], $fk['columns'][0]];
                    }
                }
            }
        }

        foreach ($keys[$table] as [$other, $column]) {
            if (DB::table($other)->where($column, $id)->exists()) {
                return true;
            }
        }

        return false;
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
            $r->row_number, $r->status, json_encode(self::publicIds($r->created_ids)), collect($r->errors ?? [])->pluck('message')->implode('; '),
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
