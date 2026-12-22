<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\ReportCard;
use App\Models\Sis\StaffAssignment;
use App\Models\Student;
use App\Models\Section;
use App\Services\Sis\CommentDrafts;
use App\Services\Sis\Gradebook;
use App\Services\Sis\ReportCards;
use App\Services\Sis\Sis;
use App\Services\Sis\SisAudit;
use App\Services\Sis\SisPolicy;
use App\Models\Sis\ReportComment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Reports: the report card workflow (draft, comments, review, approve, publish) and the card PDF. */
class ReportsController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_reports.view');
        Sis::assertEnabled();
        $user = auth('web')->user();

        $year = Sis::currentYear();
        $periods = $year ? GradingPeriod::whereHas('term', fn ($q) => $q->where('academic_year_id', $year->id))->orderBy('starts_on')->get() : collect();
        $period = $periods->firstWhere('id', (int) $request->query('period')) ?? $periods->first();
        $sections = $year ? Section::where('academic_year_id', $year->id)->orderBy('name')->get(['id', 'name', 'grade_id']) : collect();
        // A teacher sees only the sections they teach. Approvers and whole-school staff see all of them.
        if (! $this->approverSeesAll($user) && ! SisPolicy::seesWholeSchool($user)) {
            $sections = $sections->filter(fn ($s) => $this->teachesSection($user, $s))->values();
        }

        $cards = collect();
        if ($period) {
            $query = ReportCard::with('student:id,first_name,last_name,first_name_ar,last_name_ar,student_no', 'section:id,name')
                ->where('grading_period_id', $period->id)->orderBy('id');
            if ($request->query('section')) {
                $query->where('section_id', (int) $request->query('section'));
            }
            if ($request->query('status') && in_array($request->query('status'), ReportCard::STATUSES, true)) {
                $query->where('status', $request->query('status'));
            }
            $ids = $this->approverSeesAll($user) ? null : SisPolicy::visibleStudentIds($user);
            if ($ids !== null) {
                $query->whereIn('student_id', $ids);
            }
            $cards = $query->limit(300)->get();
        }

        $counts = collect(ReportCard::STATUSES)->mapWithKeys(fn ($s) => [$s => $cards->where('status', $s)->count()]);

        return Inertia::render('Sis/Reports/Index', [
            'periods' => $periods->map(fn (GradingPeriod $p) => ['id' => $p->id, 'name' => $p->name])->values(),
            'period' => $period ? ['id' => $period->id, 'name' => $period->name] : null,
            'sections' => $sections->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'filters' => ['section' => $request->query('section'), 'status' => $request->query('status')],
            'statusCounts' => $counts,
            'cards' => $cards->map(fn (ReportCard $c) => [
                'id' => $c->id,
                'studentName' => $c->student?->fullName(),
                'studentNameAr' => trim(($c->student?->first_name_ar ?? '').' '.($c->student?->last_name_ar ?? '')) ?: null,
                'studentNo' => $c->student?->student_no,
                'section' => $c->section?->name,
                'status' => $c->status,
                'revision' => (int) $c->revision,
                'checks' => ReportCards::checks($c),
            ])->values(),
            'can' => [
                'edit' => (bool) $user->can('sis_reports.edit'),
                'approve' => (bool) $user->can('sis_reports.approve'),
                'publish' => (bool) $user->can('sis_reports.publish'),
            ],
            'statuses' => ReportCard::STATUSES,
        ]);
    }

    /** A report template for a curriculum (or the general one) with its layout. */
    public function storeTemplate(Request $request)
    {
        $this->must('sis_setup.edit');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'layout' => ['required', Rule::in(array_keys(\App\Services\Sis\ReportTemplates::LAYOUTS))],
            'curriculum_id' => ['nullable', 'integer', Rule::exists('curricula', 'id')->where('school_id', \App\Support\Tenant::id())],
            'is_default' => ['nullable', 'boolean'],
        ]);
        $template = \App\Models\Sis\ReportTemplate::create([
            'school_id' => \App\Support\Tenant::id(), 'name' => $data['name'], 'layout' => $data['layout'],
            'curriculum_id' => $data['curriculum_id'] ?? null, 'is_default' => (bool) ($data['is_default'] ?? false),
            'sections' => array_map(fn ($key) => ['key' => $key, 'shown' => true], \App\Services\Sis\ReportTemplates::SECTIONS),
        ]);
        SisAudit::record('sis.reports.template', $template, null, $template->toArray(), 'ui', auth('web')->user());

        return $this->ok(__('sis_reports.template_saved'));
    }

    public function generate(Request $request)
    {
        $this->must('sis_reports.edit');
        $data = $request->validate([
            'grading_period_id' => ['required', 'integer'],
            'section_id' => ['required', 'integer'],
        ]);
        $period = GradingPeriod::findOrFail($data['grading_period_id']);
        $section = Section::findOrFail($data['section_id']);
        $user = auth('web')->user();
        if (! $this->approverSeesAll($user) && ! SisPolicy::seesWholeSchool($user) && ! $this->teachesSection($user, $section)) {
            abort(404);
        }
        $made = ReportCards::generate($period, $section, auth('web')->user());

        if ($made === 0) {
            // Say why nothing was made, so the office does not have to guess.
            $placed = \App\Models\Sis\SectionPlacement::onDate($period->ends_on->toDateString())->where('section_id', $section->id)->count();
            $why = $placed === 0
                ? __('ui.report_cards.no_students_were_placed_in', ['section' => $section->name, 'date' => $period->ends_on->locale(app()->getLocale())->translatedFormat('d M Y'), 'period' => $period->name])
                : __('ui.report_cards.report_cards_already_exist_for', ['section' => $section->name, 'period' => $period->name]);

            return back()->with('error', $why);
        }

        return $this->ok(__('sis_reports.generated', ['count' => $made]));
    }

    public function transition(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:300'],
            'ids.*' => ['integer'],
            'to' => ['required', Rule::in(['review', 'draft', 'approved', 'published'])],
            'note' => ['nullable', 'string', 'max:255'],
            'notify' => ['nullable', 'boolean'],
        ]);
        $cards = [];
        foreach ($data['ids'] as $id) {
            $card = ReportCard::findOrFail($id);
            $this->visibleOrFail($card->student);
            $cards[] = $card;
        }
        $result = ReportCards::transition($cards, $data['to'], auth('web')->user(), $data['note'] ?? null, (bool) ($data['notify'] ?? false));

        $message = __('sis_reports.moved', ['count' => count($result['moved'])]);
        if ($result['refused']) {
            $reasons = collect($result['refused'])->map(fn ($r) => '#'.$r['id'].': '.$r['reason'])->implode(' ');

            return back()->with('success', $message)->with('error', $reasons);
        }

        return $this->ok($message);
    }

    public function card(Request $request)
    {
        $this->must('sis_reports.view');
        $card = ReportCard::with('student', 'period', 'revisions.creator:id,name')->findOrFail($request->route('card'));
        $this->visibleOrFail($card->student);
        $user = auth('web')->user();

        $groups = ClassGroup::whereIn('id', \App\Models\Sis\TermResult::where('student_id', $card->student_id)
            ->where('grading_period_id', $card->grading_period_id)->select('class_group_id'))
            ->with('course.subject:id,name_en,name_ar')->get();
        $comments = ReportComment::where('report_card_id', $card->id)->get();

        return Inertia::render('Sis/Reports/Card', [
            'card' => [
                'id' => $card->id,
                'status' => $card->status,
                'revision' => (int) $card->revision,
                'student' => ['id' => $card->student_id, 'name' => $card->student?->fullName(), 'studentNo' => $card->student?->student_no],
                'period' => ['id' => $card->grading_period_id, 'name' => $card->period?->name],
                'returnNote' => $card->return_note,
                'layout' => $card->template?->layout ?? 'british',
                'checks' => ReportCards::checks($card),
                'pdfPath' => '/sis/reports/cards/'.$card->id.'/pdf',
                'subjects' => $groups->map(fn (ClassGroup $g) => [
                    'id' => $g->id,
                    'name' => $g->course?->subject?->displayName() ?? $g->name,
                    'comment' => $comments->firstWhere('class_group_id', $g->id)?->body_en,
                    'commentAr' => $comments->firstWhere('class_group_id', $g->id)?->body_ar,
                    'canComment' => Gradebook::canGrade($user, $g),
                ])->values(),
                'homeroom' => [
                    'en' => $comments->firstWhere('class_group_id', null)?->body_en,
                    'ar' => $comments->firstWhere('class_group_id', null)?->body_ar,
                    'effort' => $comments->firstWhere('class_group_id', null)?->effort,
                    'extra' => $comments->firstWhere('class_group_id', null)?->extra ?? [],
                ],
                'revisions' => $card->revisions->map(fn ($r) => [
                    'revision' => (int) $r->revision, 'status' => $r->status, 'reason' => $r->reason,
                    'createdAt' => $r->created_at?->toDateTimeString(), 'createdBy' => $r->creator?->name,
                ])->values(),
            ],
            'can' => [
                'comment' => (bool) $user->can('sis_reports.edit') && ! $card->isLocked(),
                'sendForReview' => (bool) $user->can('sis_reports.edit') && $card->status === 'draft',
                'approve' => (bool) $user->can('sis_reports.approve') && $card->status === 'review',
                'return' => (bool) $user->can('sis_reports.approve') && $card->status === 'review',
                'publish' => (bool) $user->can('sis_reports.publish') && $card->status === 'approved',
                'unpublish' => (bool) $user->can('sis_reports.publish') && $card->status === 'published',
                'revise' => (bool) $user->can('sis_reports.edit') && in_array($card->status, ['approved', 'published'], true),
            ],
            'ai' => ['enabled' => \App\Services\Ai::feature('sis_report_comments')],
        ]);
    }

    public function saveComment(Request $request)
    {
        $this->must('sis_reports.edit');
        $card = ReportCard::findOrFail($request->route('card'));
        $this->visibleOrFail($card->student);
        $data = $request->validate([
            'class_group_id' => ['nullable', 'integer'],
            'body_en' => ['nullable', 'string', 'max:2000'],
            'body_ar' => ['nullable', 'string', 'max:2000'],
            'effort' => ['nullable', Rule::in(['excellent', 'good', 'satisfactory', 'needs_improvement'])],
            'extra' => ['nullable', 'array'],
            'extra.*' => ['nullable', 'string', 'max:2000'],
            'source' => ['nullable', Rule::in(['manual', 'ai'])],
        ]);
        $group = null;
        if (! empty($data['class_group_id'])) {
            $group = ClassGroup::findOrFail($data['class_group_id']);
            if (! Gradebook::canGrade(auth('web')->user(), $group)) {
                throw new \App\Exceptions\NoAccess('sis_reports.edit');
            }
        }
        ReportCards::saveComment($card, $group, $data, auth('web')->user());

        return $this->ok(__('sis_reports.comment_saved'));
    }

    /** A suggested comment for one subject or the homeroom. Returned as JSON; nothing is saved until staff save it. */
    public function commentDraft(Request $request)
    {
        $this->must('sis_reports.edit');
        $card = ReportCard::with('student', 'period')->findOrFail($request->route('card'));
        $this->visibleOrFail($card->student);
        if ($card->isLocked()) {
            throw ValidationException::withMessages(['status' => __('sis_reports.error_locked')]);
        }
        $data = $request->validate(['class_group_id' => ['nullable', 'integer']]);
        $group = null;
        if (! empty($data['class_group_id'])) {
            $group = ClassGroup::with('course.subject:id,name_en,name_ar')->findOrFail($data['class_group_id']);
            if (! Gradebook::canGrade(auth('web')->user(), $group)) {
                throw new \App\Exceptions\NoAccess('sis_reports.edit');
            }
        }

        return response()->json(CommentDrafts::draft($card, $group, auth('web')->user()));
    }

    public function revise(Request $request)
    {
        $this->must('sis_reports.edit');
        $card = ReportCard::findOrFail($request->route('card'));
        $this->visibleOrFail($card->student);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);
        ReportCards::revise($card, $data['reason'], auth('web')->user());

        return $this->ok(__('sis_reports.revised'));
    }

    public function pdf(Request $request)
    {
        $this->must('sis_reports.view');
        $card = ReportCard::with('student', 'period')->findOrFail($request->route('card'));
        $this->visibleOrFail($card->student);

        $bytes = $card->status === 'published' && $card->pdf_path && Storage::disk('local')->exists($card->pdf_path)
            ? Storage::disk('local')->get($card->pdf_path)
            : ReportCards::pdf($card);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="report-card-'.$card->id.'-r'.$card->revision.'.pdf"',
        ]);
    }

    private function visibleOrFail(?Student $student): void
    {
        $user = auth('web')->user();
        if (! $student || (! $this->approverSeesAll($user) && ! SisPolicy::canSeeStudent($user, $student))) {
            throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
        }
    }

    /**
     * Heads of department and registrars approve and publish for the whole school, so they see every card.
     * Teachers only see the students they teach (SisPolicy).
     */
    private function approverSeesAll(\App\Models\User $user): bool
    {
        return $user->can('sis_reports.approve') || $user->can('sis_reports.publish');
    }

    /** True when the user has a teaching assignment today in this section, or in one of its class groups. */
    private function teachesSection(\App\Models\User $user, Section $section): bool
    {
        return StaffAssignment::where('user_id', $user->id)->onDate(Carbon::today()->toDateString())
            ->where(fn ($q) => $q->where('section_id', $section->id)
                ->orWhereIn('class_group_id', ClassGroup::where('section_id', $section->id)->select('id')))
            ->exists();
    }
}
