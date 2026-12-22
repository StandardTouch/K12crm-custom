<?php

namespace App\Services\Sis;

use App\Models\School;
use App\Models\Section;
use App\Models\Sis\AttendanceMark;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\ReportCard;
use App\Models\Sis\ReportCardRevision;
use App\Models\Sis\ReportComment;
use App\Models\Sis\ScoreCorrection;
use App\Models\Sis\SectionPlacement;
use App\Models\Sis\TermResult;
use App\Models\Student;
use App\Models\User;
use App\Services\Pdf;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Report cards: drafts from results, comments, review, approval, publishing, revisions and the PDF.
 *
 *  draft -> review (sis_reports.edit) -> approved (sis_reports.approve, needs the checks) -> published (sis_reports.publish)
 *  published -> approved (unpublish, needs a reason and sis_reports.publish)
 *  review -> draft (returned with a note)
 *
 * Approved and published cards cannot change. A revision copies the current card into the revisions table and
 * makes the card a draft again with the next revision number.
 */
class ReportCards
{
    /** Creates a draft card for each student in the section who has none for the period. Returns how many were made. */
    public static function generate(GradingPeriod $period, Section $section, User $by): int
    {
        Sis::assertEnabled();
        $template = ReportTemplates::forCurriculum($section->grade?->curriculum_id ?? null);
        $studentIds = SectionPlacement::onDate($period->ends_on->toDateString())->where('section_id', $section->id)->pluck('student_id');

        $made = 0;
        foreach (Student::whereIn('id', $studentIds)->get() as $student) {
            $exists = ReportCard::where('student_id', $student->id)->where('grading_period_id', $period->id)->exists();
            if ($exists) {
                continue;
            }
            $card = ReportCard::create([
                'school_id' => Tenant::id(), 'student_id' => $student->id, 'grading_period_id' => $period->id,
                'term_id' => $period->term_id, 'section_id' => $section->id, 'template_id' => $template->id,
                'status' => 'draft', 'revision' => 1, 'is_demo' => (bool) $period->is_demo,
            ]);
            $card->forceFill(['data' => self::snapshot($card)])->save();
            SisAudit::record('sis.reports.generate', $card, null, ['status' => 'draft'], 'ui', $by);
            $made++;
        }

        return $made;
    }

    /** The data the PDF is drawn from: student, period, results per subject, attendance, comments and effort. */
    public static function snapshot(ReportCard $card): array
    {
        $card->loadMissing('student', 'period', 'section.grade', 'template');
        $student = $card->student;
        $period = $card->period;
        $school = Tenant::school() ?? School::find($card->school_id);

        $comments = ReportComment::where('report_card_id', $card->id)->get();
        $byGroup = $comments->whereNotNull('class_group_id')->keyBy('class_group_id');
        $homeroom = $comments->firstWhere('class_group_id', null);
        $extra = (array) ($homeroom?->extra ?? []);

        $results = TermResult::with('classGroup.course.subject:id,name_en,name_ar')
            ->where('student_id', $student->id)->where('grading_period_id', $period->id)
            ->get()
            ->sortBy(fn (TermResult $r) => $r->classGroup?->course?->subject?->name_en)
            ->map(function (TermResult $r) use ($byGroup) {
                $comment = $byGroup->get($r->class_group_id);

                return [
                    'classGroupId' => $r->class_group_id,
                    'subject' => $r->classGroup?->course?->subject?->name_en ?? $r->classGroup?->name,
                    'subjectAr' => $r->classGroup?->course?->subject?->name_ar,
                    'classGroup' => $r->classGroup?->name,
                    'percent' => $r->percent === null ? null : (float) $r->percent,
                    'band' => $r->band,
                    'points' => $r->points === null ? null : (float) $r->points,
                    'credits' => $r->classGroup?->course?->credits === null ? null : (float) $r->classGroup->course->credits,
                    'comment' => $comment?->body_en,
                    'commentAr' => $comment?->body_ar,
                ];
            })->values()->all();

        $history = self::historyRows($student, $period);
        $attendance = self::attendance($student, $period);
        $layout = ReportLayouts::build($card->template?->layout ?? 'british', $results, $history, $extra, $attendance, $homeroom?->effort);

        return [
            'school' => $school?->name,
            'student' => [
                'id' => $student->id,
                'name' => $student->fullName(),
                'nameAr' => trim(($student->first_name_ar ?? '').' '.($student->last_name_ar ?? '')) ?: null,
                'studentNo' => $student->student_no,
                'section' => $card->section?->name,
                'grade' => $card->section?->grade?->name,
            ],
            'period' => [
                'id' => $period->id, 'name' => $period->name,
                'startsOn' => $period->starts_on?->toDateString(), 'endsOn' => $period->ends_on?->toDateString(),
            ],
            'template' => ['id' => $card->template_id, 'name' => $card->template?->name, 'layout' => $card->template?->layout ?? 'british'],
            'results' => $results,
            'layout' => $layout,
            'attendance' => $attendance,
            'homeroom' => [
                'en' => $homeroom?->body_en,
                'ar' => $homeroom?->body_ar,
                'effort' => $homeroom?->effort,
                'extra' => $extra,
            ],
            'snapshotAt' => now()->toIso8601String(),
        ];
    }

    /** Result rows from the student's other published periods, for cumulative GPA. */
    private static function historyRows(Student $student, GradingPeriod $period): array
    {
        return ReportCard::where('student_id', $student->id)->where('status', 'published')
            ->where('grading_period_id', '!=', $period->id)->get()
            ->flatMap(fn (ReportCard $c) => $c->data['results'] ?? [])->values()->all();
    }

    /** Attendance counts for the period, from marks. Present counts the codes that count as present. */
    public static function attendance(Student $student, GradingPeriod $period): array
    {
        $marks = AttendanceMark::with(['code:id,category,counts_present', 'register:id,date'])
            ->where('student_id', $student->id)
            ->whereHas('register', fn ($q) => $q->whereBetween('date', [$period->starts_on->toDateString(), $period->ends_on->toDateString()]))
            ->get();

        $out = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'total' => $marks->count()];
        foreach ($marks as $mark) {
            $category = $mark->code?->category;
            if ($mark->code?->counts_present) {
                $out['present']++;
            }
            if ($category === 'late') {
                $out['late']++;
            } elseif ($category === 'absent') {
                $out['absent']++;
            } elseif ($category === 'excused') {
                $out['excused']++;
            }
        }
        $out['percent'] = $out['total'] > 0 ? round(($out['present'] + $out['late']) / $out['total'] * 100, 1) : null;

        return $out;
    }

    /**
     * Readiness checks: every class group has a mark, the homeroom comment is written, and no correction is pending.
     * Each check says what is missing.
     *
     * @return array{marks: array{ok: bool, done: int, total: int}, comments: array{ok: bool, en: bool, ar: bool}, corrections: array{ok: bool, pending: int}}
     */
    public static function checks(ReportCard $card): array
    {
        $card->loadMissing('student', 'period');
        $groupIds = \App\Models\Sis\ClassGroupMember::where('student_id', $card->student_id)
            ->onDate($card->period->ends_on->toDateString())->pluck('class_group_id')->unique();
        $done = TermResult::where('student_id', $card->student_id)->where('grading_period_id', $card->grading_period_id)
            ->whereIn('class_group_id', $groupIds)->whereNotNull('percent')->count();
        $home = ReportComment::where('report_card_id', $card->id)->whereNull('class_group_id')->first();
        $pending = ScoreCorrection::where('student_id', $card->student_id)->where('status', 'pending')
            ->whereHas('assessment', fn ($q) => $q->where('grading_period_id', $card->grading_period_id))->count();

        $en = filled($home?->body_en);
        $ar = filled($home?->body_ar);

        return [
            'marks' => ['ok' => $done >= $groupIds->count(), 'done' => $done, 'total' => $groupIds->count()],
            'comments' => ['ok' => $en, 'en' => $en, 'ar' => $ar],
            'corrections' => ['ok' => $pending === 0, 'pending' => $pending],
        ];
    }

    /** Saves a comment on a draft or review card. A class group comment is per subject; null is the homeroom comment. */
    public static function saveComment(ReportCard $card, ?ClassGroup $classGroup, array $data, User $by): ReportComment
    {
        Sis::assertEnabled();
        self::refuseIfLocked($card);

        $existing = ReportComment::where('report_card_id', $card->id)->where('class_group_id', $classGroup?->id)->first();
        $comment = ReportComment::updateOrCreate(
            ['report_card_id' => $card->id, 'class_group_id' => $classGroup?->id],
            [
                'school_id' => Tenant::id(),
                'author_id' => $by->id,
                'body_en' => filled($data['body_en'] ?? null) ? trim($data['body_en']) : null,
                'body_ar' => filled($data['body_ar'] ?? null) ? trim($data['body_ar']) : null,
                'effort' => $data['effort'] ?? null,
                'source' => $data['source'] ?? 'manual',
                'extra' => array_key_exists('extra', $data) ? self::cleanExtra($data['extra']) : $existing?->extra,
            ],
        );
        $card->forceFill(['data' => self::snapshot($card->fresh())])->save();
        SisAudit::record('sis.reports.comment', $comment, null, $comment->toArray(), 'ui', $by);

        return $comment;
    }

    /** Keeps only the known extra text fields, trimmed and capped. */
    public static function cleanExtra(?array $extra): ?array
    {
        $keys = ['atl', 'tok', 'ee', 'cas', 'coscholastic', 'areas'];
        $out = [];
        foreach ($keys as $key) {
            $value = trim((string) ($extra[$key] ?? ''));
            if ($value !== '') {
                $out[$key] = mb_substr($value, 0, 2000);
            }
        }

        return $out ?: null;
    }

    /**
     * Moves cards to a new status. Returns the ids that moved and those that could not (with the reason).
     *
     * @param  list<ReportCard>  $cards
     * @return array{moved: list<int>, refused: list<array{id: int, reason: string}>}
     */
    public static function transition(array $cards, string $to, User $by, ?string $note = null, bool $notify = false): array
    {
        Sis::assertEnabled();
        $moved = [];
        $refused = [];
        foreach ($cards as $card) {
            try {
                self::move($card, $to, $by, $note);
                $moved[] = $card->id;
            } catch (ValidationException $e) {
                $refused[] = ['id' => $card->id, 'reason' => collect($e->errors())->flatten()->first()];
            }
        }

        if ($to === 'published' && $notify && $moved !== []) {
            \App\Jobs\Sis\NotifyReportCardsPublished::dispatch(Tenant::id(), $moved);
        }

        return ['moved' => $moved, 'refused' => $refused, 'notify' => $notify && $moved !== []];
    }

    /** One message per guardian about the published cards of their children. Returns how many were sent. */
    public static function notifyPublished(array $cardIds): int
    {
        $cards = ReportCard::with('student', 'period')->whereIn('id', $cardIds)->where('status', 'published')->get()->keyBy('student_id');
        $sent = 0;
        foreach (Notices::guardiansFor($cards->keys())->groupBy(fn ($row) => $row[0]->id) as $guardianId => $rows) {
            $mine = $rows->map(fn ($row) => $cards->get($row[1]))->filter()->unique('id')->sortBy('id')->values();
            $dedupe = 'report_published:'.md5($mine->map(fn ($c) => $c->id.'-r'.$c->revision)->implode(',')).':guardian:'.$guardianId;
            $delivery = Notices::messageGuardian(
                $rows->first()[0], $mine->count() === 1 ? $mine->first()->student_id : null, 'report', 'sis_report_published',
                [
                    'student.names' => $mine->map(fn ($c) => $c->student->fullName())->implode(', '),
                    'period.name' => $mine->map(fn ($c) => $c->period?->name)->unique()->implode(', '),
                ],
                $dedupe
            );
            if ($delivery->status === 'sent') {
                $sent++;
            }
        }

        return $sent;
    }

    /** Copies the card to revisions and makes it a draft again with revision n+1. */
    public static function revise(ReportCard $card, string $reason, User $by): ReportCard
    {
        Sis::assertEnabled();
        if (! in_array($card->status, ['approved', 'published'], true)) {
            throw ValidationException::withMessages(['status' => __('sis_reports.error_not_locked')]);
        }

        return DB::transaction(function () use ($card, $reason, $by) {
            ReportCardRevision::create([
                'school_id' => Tenant::id(), 'report_card_id' => $card->id, 'revision' => $card->revision,
                'status' => $card->status, 'data' => $card->data, 'pdf_path' => $card->pdf_path,
                'reason' => mb_substr($reason, 0, 255), 'created_by' => $by->id, 'created_at' => now(),
            ]);
            $before = ['revision' => $card->revision, 'status' => $card->status];
            $card->forceFill([
                'revision' => $card->revision + 1, 'status' => 'draft', 'return_note' => null,
                'approved_by' => null, 'approved_at' => null,
            ])->save();
            $card->forceFill(['data' => self::snapshot($card->fresh())])->save();
            SisAudit::record('sis.reports.revision', $card, $before, ['revision' => $card->revision, 'status' => 'draft'], 'ui', $by);

            return $card->fresh();
        });
    }

    /** Renders the card to PDF. Published cards are stored; anything else is drawn as a DRAFT and not stored. */
    public static function pdf(ReportCard $card): string
    {
        $card->loadMissing('student', 'period');
        $draft = $card->status !== 'published';
        $data = $card->data ?? self::snapshot($card);

        return Pdf::bytes('pdf.report-card', [
            'card' => $card,
            'data' => $data,
            'draft' => $draft,
        ]);
    }

    /** Stores the published PDF for a card (called on publish). */
    public static function storePdf(ReportCard $card): string
    {
        $path = 'sis/'.$card->school_id.'/reports/card-'.$card->id.'-r'.$card->revision.'.pdf';
        Storage::disk('local')->put($path, self::pdf($card));
        $card->forceFill(['pdf_path' => $path])->save();

        return $path;
    }

    private static function move(ReportCard $card, string $to, User $by, ?string $note): void
    {
        $from = $card->status;
        $rules = [
            'review' => ['from' => ['draft'], 'perm' => 'sis_reports.edit'],
            'draft' => ['from' => ['review'], 'perm' => 'sis_reports.approve', 'note' => true],
            'approved' => ['from' => ['review'], 'perm' => 'sis_reports.approve', 'checks' => true],
            'published' => ['from' => ['approved'], 'perm' => 'sis_reports.publish'],
            'unpublish' => ['from' => ['published'], 'perm' => 'sis_reports.publish', 'note' => true],
        ];
        $key = $to === 'approved' && $from === 'published' ? 'unpublish' : $to;
        $rule = $rules[$key] ?? throw ValidationException::withMessages(['to' => __('sis_reports.error_transition')]);

        if (! $by->can($rule['perm'])) {
            throw ValidationException::withMessages(['perm' => __('sis_reports.error_no_permission')]);
        }
        if (! in_array($from, $rule['from'], true)) {
            throw ValidationException::withMessages(['status' => __('sis_reports.error_from', ['status' => $from])]);
        }
        if (! empty($rule['note']) && trim((string) $note) === '') {
            throw ValidationException::withMessages(['note' => __('sis_reports.error_note_required')]);
        }
        if (! empty($rule['checks'])) {
            $checks = self::checks($card);
            if (! $checks['marks']['ok'] || ! $checks['comments']['ok'] || ! $checks['corrections']['ok']) {
                throw ValidationException::withMessages(['checks' => __('sis_reports.error_checks')]);
            }
        }

        $newStatus = match ($key) {
            'unpublish' => 'approved',
            default => $key,
        };

        DB::transaction(function () use ($card, $key, $by, $note, $newStatus) {
            $before = ['status' => $card->status];
            $attributes = ['status' => $newStatus];
            if ($newStatus === 'approved' && $key === 'approved') {
                $attributes += ['approved_by' => $by->id, 'approved_at' => now()];
            }
            if ($key === 'draft' || $key === 'unpublish') {
                $attributes['return_note'] = mb_substr((string) $note, 0, 255);
            }
            if ($newStatus === 'published') {
                $attributes += ['published_by' => $by->id, 'published_at' => now()];
            }
            $card->forceFill($attributes)->save();
            if ($newStatus === 'published') {
                self::storePdf($card->fresh());
            }
            SisAudit::record('sis.reports.'.$key, $card, $before, ['status' => $card->status, 'note' => $note], 'ui', $by);
        });
    }

    private static function refuseIfLocked(ReportCard $card): void
    {
        if ($card->isLocked()) {
            throw ValidationException::withMessages(['status' => __('sis_reports.error_locked')]);
        }
    }
}
