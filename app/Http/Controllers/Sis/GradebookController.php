<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\Assessment;
use App\Models\Sis\AssessmentScore;
use App\Models\Sis\ClassGroup;
use App\Models\Sis\ClassGroupMember;
use App\Models\Sis\GradingPeriod;
use App\Models\Sis\ScoreCorrection;
use App\Models\Sis\TermResult;
use App\Models\Sis\AcademicYear;
use App\Services\Sis\Gradebook;
use App\Services\Sis\Grading;
use App\Services\Sis\Sis;
use App\Services\Sis\SisRuleException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** SIS > Gradebook: the grid for one class group and grading period, score entry, locks and corrections. */
class GradebookController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_grades.view');
        Sis::assertEnabled();
        $user = auth('web')->user();

        $groups = Gradebook::classGroupsFor($user);
        $selected = $groups->firstWhere('id', (int) $request->query('class_group')) ?? $groups->first();
        $year = $selected ? AcademicYear::find($selected->academic_year_id) : Sis::currentYear();
        $periods = $year ? GradingPeriod::whereHas('term', fn ($q) => $q->where('academic_year_id', $year->id))->orderBy('starts_on')->get() : collect();
        $period = $periods->firstWhere('id', (int) $request->query('period')) ?? $periods->first();

        $payload = [
            'classGroups' => $groups->map(fn (ClassGroup $g) => [
                'id' => $g->id, 'name' => $g->name, 'course' => $g->course?->subject?->displayName(),
                'section' => $g->section?->name,
            ])->values(),
            'periods' => $periods->map(fn (GradingPeriod $p) => ['id' => $p->id, 'name' => $p->name])->values(),
            'selected' => null,
            'grid' => null,
            'can' => [
                'enter' => false, 'weights' => false, 'lock' => (bool) $user->can('sis_grades.lock'), 'unlock' => (bool) $user->can('sis_grades.unlock'),
                'requestCorrection' => (bool) $user->can('sis_grades.enter'), 'approveCorrection' => (bool) $user->can('sis_grades.correct'),
            ],
        ];

        if ($selected && $period) {
            $locked = Gradebook::isLocked($selected, $period);
            $canGrade = Gradebook::canGrade($user, $selected) && $user->can('sis_grades.enter');
            $payload['can']['enter'] = $canGrade && ! $locked;
            $payload['can']['weights'] = $canGrade && ! $locked;
            $payload['selected'] = ['id' => $selected->id, 'name' => $selected->name, 'periodId' => $period->id];
            $payload['grid'] = $this->grid($selected, $period, $locked);
        }

        return Inertia::render('Sis/Gradebook/Index', $payload);
    }

    public function storeAssessment(Request $request)
    {
        $this->must('sis_grades.enter');
        $data = $request->validate([
            'class_group_id' => ['required', 'integer'],
            'grading_period_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:40'],
            'weight' => ['nullable', 'numeric', 'between:0,100'],
            'max_score' => ['required', 'numeric', 'gt:0', 'max:10000'],
            'due_on' => ['nullable', 'date'],
            'allow_over_max' => ['nullable', 'boolean'],
        ]);
        $group = $this->groupOrFail($data['class_group_id'], 'sis_grades.enter');
        $period = GradingPeriod::findOrFail($data['grading_period_id']);
        Gradebook::createAssessment($group, $period, $data, auth('web')->user());

        return $this->ok(__('sis_gradebook.saved'));
    }

    public function updateAssessment(Request $request)
    {
        $this->must('sis_grades.enter');
        $assessment = Assessment::findOrFail($request->route('assessment'));
        $this->groupOrFail($assessment->class_group_id, 'sis_grades.enter');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:40'],
            'weight' => ['required', 'numeric', 'between:0,100'],
            'max_score' => ['required', 'numeric', 'gt:0', 'max:10000'],
            'due_on' => ['nullable', 'date'],
            'allow_over_max' => ['nullable', 'boolean'],
        ]);
        Gradebook::updateAssessment($assessment, $data, auth('web')->user());
        Gradebook::compute($assessment->classGroup, $assessment->period);

        return $this->ok(__('sis_gradebook.saved'));
    }

    public function saveScores(Request $request)
    {
        $this->must('sis_grades.enter');
        $assessment = Assessment::findOrFail($request->route('assessment'));
        $this->groupOrFail($assessment->class_group_id, 'sis_grades.enter');
        $data = $request->validate([
            'changes' => ['required', 'array', 'max:500'],
            'changes.*.student_id' => ['required', 'integer'],
            'changes.*.status' => ['required', Rule::in(AssessmentScore::STATUSES)],
            'changes.*.score' => ['nullable', 'numeric'],
            'changes.*.comment' => ['nullable', 'string', 'max:1000'],
            'changes.*.rubric' => ['nullable', 'array', 'max:20'],
            'changes.*.version' => ['nullable', 'integer'],
        ]);
        $count = Gradebook::saveScores($assessment, $data['changes'], auth('web')->user());

        return $this->ok(__('sis_gradebook.scores_saved', ['count' => $count]));
    }

    public function import(Request $request)
    {
        $this->must('sis_grades.enter');
        $assessment = Assessment::findOrFail($request->route('assessment'));
        $this->groupOrFail($assessment->class_group_id, 'sis_grades.enter');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $result = Gradebook::importCsv($assessment, (string) $request->file('file')->get(), auth('web')->user());
        Gradebook::compute($assessment->classGroup, $assessment->period);

        return back()->with('import_result', $result)->with('success', __('sis_gradebook.import_done', [
            'updated' => $result['updated'], 'skipped' => $result['skipped'],
        ]));
    }

    public function lock(Request $request)
    {
        $this->must('sis_grades.lock');
        $data = $request->validate([
            'class_group_id' => ['nullable', 'integer'],
            'grading_period_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $period = GradingPeriod::findOrFail($data['grading_period_id']);
        $group = ! empty($data['class_group_id']) ? ClassGroup::findOrFail($data['class_group_id']) : null;
        Gradebook::lock($group, $period, auth('web')->user(), $data['reason']);

        return $this->ok(__('sis_gradebook.locked'));
    }

    public function unlock(Request $request)
    {
        $this->must('sis_grades.unlock');
        $data = $request->validate([
            'class_group_id' => ['nullable', 'integer'],
            'grading_period_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);
        $period = GradingPeriod::findOrFail($data['grading_period_id']);
        $group = ! empty($data['class_group_id']) ? ClassGroup::findOrFail($data['class_group_id']) : null;
        try {
            Gradebook::unlock($group, $period, auth('web')->user(), $data['reason']);
        } catch (SisRuleException $e) {
            return back()->withErrors(['unlock' => $e->getMessage()]);
        }

        return $this->ok(__('sis_gradebook.unlocked'));
    }

    public function requestCorrection(Request $request)
    {
        $this->must('sis_grades.enter');
        $score = AssessmentScore::findOrFail($request->route('score'));
        $this->groupOrFail($score->assessment->class_group_id, 'sis_grades.enter');
        $data = $request->validate([
            'new_score' => ['nullable', 'numeric', 'min:0'],
            'new_status' => ['required', Rule::in(AssessmentScore::STATUSES)],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);
        Gradebook::requestCorrection($score, ['score' => $data['new_score'] ?? null, 'status' => $data['new_status']], $data['reason'], auth('web')->user());

        return $this->ok(__('sis_gradebook.correction_sent'));
    }

    public function decideCorrection(Request $request)
    {
        $this->must('sis_grades.correct');
        $correction = ScoreCorrection::findOrFail($request->route('correction'));
        abort_unless(Gradebook::canGrade(auth('web')->user(), $correction->assessment->classGroup), 404);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        Gradebook::decideCorrection($correction, $data['decision'] === 'approve', $data['note'] ?? null, auth('web')->user());

        return $this->ok(__('sis_gradebook.correction_decided'));
    }

    /** The grid: students, assessments, scores, term marks, pending corrections and the scheme. */
    private function grid(ClassGroup $group, GradingPeriod $period, bool $locked): array
    {
        $assessments = Assessment::where('class_group_id', $group->id)->where('grading_period_id', $period->id)->orderBy('id')->get();
        $members = ClassGroupMember::with('student:id,first_name,last_name,first_name_ar,last_name_ar,student_no,preferred_name')
            ->where('class_group_id', $group->id)->onDate(now()->toDateString())->get()
            ->sortBy(fn ($m) => $m->student?->fullName())->values();

        $scores = AssessmentScore::whereIn('assessment_id', $assessments->pluck('id'))->get()
            ->groupBy('student_id');
        $results = TermResult::where('class_group_id', $group->id)->where('grading_period_id', $period->id)->get()->keyBy('student_id');
        $corrections = ScoreCorrection::with('assessment:id,name', 'requester:id,name')
            ->whereIn('assessment_id', $assessments->pluck('id'))->where('status', 'pending')->orderBy('id')->get();
        $lock = \App\Models\Sis\PeriodLock::with('lockedBy:id,name')->where('grading_period_id', $period->id)
            ->where(fn ($q) => $q->where('class_group_id', $group->id)->orWhereNull('class_group_id'))->latest('id')->first();
        $scheme = Grading::schemeFor($group->campus_id, $group->course?->curriculum_id, $group->academic_year_id);

        return [
            'locked' => $locked,
            'lock' => $lock ? [
                'by' => $lock->lockedBy?->name, 'at' => $lock->locked_at?->toDateTimeString(),
                'reason' => $lock->reason, 'scope' => $lock->class_group_id ? 'group' : 'school',
            ] : null,
            'scheme' => $scheme ? [
                'id' => $scheme->id, 'name' => $scheme->name, 'type' => $scheme->type,
                'bands' => $scheme->bands, 'version' => $scheme->version,
            ] : null,
            'assessments' => $assessments->map(fn (Assessment $a) => [
                'id' => $a->id, 'name' => $a->name, 'category' => $a->category, 'weight' => (float) $a->weight,
                'maxScore' => (float) $a->max_score, 'dueOn' => $a->due_on?->toDateString(), 'allowOverMax' => (bool) $a->allow_over_max,
            ])->values(),
            'weightTotal' => round((float) $assessments->sum('weight'), 2),
            'students' => $members->map(fn (ClassGroupMember $m) => [
                'id' => $m->student_id,
                'name' => $m->student?->fullName(),
                'nameAr' => trim(($m->student?->first_name_ar ?? '').' '.($m->student?->last_name_ar ?? '')) ?: null,
                'studentNo' => $m->student?->student_no,
            ])->values(),
            'scores' => $members->mapWithKeys(fn ($m) => [
                $m->student_id => collect($scores->get($m->student_id, collect()))->mapWithKeys(fn (AssessmentScore $s) => [
                    $s->assessment_id => [
                        'id' => $s->id, 'value' => $s->score, 'status' => $s->status, 'comment' => $s->comment,
                        'rubric' => $s->rubric, 'version' => (int) $s->version,
                    ],
                ]),
            ]),
            'termMarks' => $members->mapWithKeys(fn ($m) => [
                $m->student_id => ($r = $results->get($m->student_id)) ? [
                    'value' => $r->percent, 'band' => $r->band, 'points' => $r->points, 'ruleVersion' => $r->rule_version,
                ] : null,
            ]),
            'corrections' => $corrections->map(fn (ScoreCorrection $c) => [
                'id' => $c->id, 'studentId' => $c->student_id, 'assessmentName' => $c->assessment?->name,
                'oldValue' => $c->old_value, 'newValue' => $c->new_value, 'oldStatus' => $c->old_status, 'newStatus' => $c->new_status,
                'reason' => $c->reason, 'requestedBy' => $c->requester?->name, 'requestedAt' => $c->created_at?->toDateTimeString(),
            ])->values(),
        ];
    }

    /** Stops with 403 unless the user may grade this class group. Returns the class group. */
    private function groupOrFail($classGroupId, string $permission): ClassGroup
    {
        $this->must($permission);
        $group = ClassGroup::findOrFail($classGroupId);
        if (! Gradebook::canGrade(auth('web')->user(), $group)) {
            throw new \App\Exceptions\NoAccess($permission);
        }

        return $group;
    }
}
