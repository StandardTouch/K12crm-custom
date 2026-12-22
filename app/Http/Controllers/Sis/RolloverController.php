<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Sis\AcademicYear;
use App\Models\Sis\RolloverItem;
use App\Models\Sis\RolloverRun;
use App\Models\Grade;
use App\Models\Section;
use App\Services\Sis\Rollover;
use App\Services\Sis\SisAudit;
use App\Services\Sis\SisRuleException;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Year-end rollover (SIS-14, screen 9). Registrars and admins; heads see the preview only. */
class RolloverController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_rollover.view');

        $years = AcademicYear::orderBy('starts_on')->get(['id', 'name', 'status']);
        $fromId = (int) $request->query('from', 0);
        $toId = (int) $request->query('to', 0);

        $run = null;
        if ($request->query('run')) {
            $run = RolloverRun::find($request->query('run'));
        } elseif ($fromId && $toId) {
            $run = RolloverRun::where('from_year_id', $fromId)->where('to_year_id', $toId)
                ->whereIn('status', ['preview', 'applying', 'failed', 'done'])->orderByDesc('id')->first();
        }

        $items = $run ? $this->items($run, $request) : null;

        return Inertia::render('Sis/Rollover/Index', [
            'run' => $run ? $this->runPayload($run) : null,
            'years' => [
                'options' => $years,
                'from' => $run ? $this->yearPayload($run->fromYear) : ($fromId ? $this->yearPayload($years->firstWhere('id', $fromId)) : null),
                'to' => $run ? $this->yearPayload($run->toYear) : ($toId ? $this->yearPayload($years->firstWhere('id', $toId)) : null),
            ],
            'summary' => $run ? Rollover::summary($run) : null,
            'items' => $items,
            'filters' => [
                'gradeId' => $request->query('grade'),
                'action' => $request->query('action'),
                'q' => (string) $request->query('q', ''),
            ],
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name'])->map(fn ($g) => ['id' => $g->id, 'name' => $g->name]),
            'sections' => $run ? Section::where('academic_year_id', $run->to_year_id)->orderBy('name')->get(['id', 'name', 'grade_id'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'gradeId' => $s->grade_id])->values() : [],
            'actions' => RolloverItem::ACTIONS,
            'can' => [
                'apply' => (bool) auth('web')->user()?->can('sis_rollover.apply'),
            ],
        ]);
    }

    /** Creates a preview for the two years, or refreshes the open one. */
    public function store(Request $request)
    {
        $this->must('sis_rollover.apply');
        $data = $request->validate([
            'fromYearId' => ['required', 'integer', Rule::exists('sis_academic_years', 'id')->where('school_id', Tenant::id())],
            'toYearId' => ['required', 'integer', Rule::exists('sis_academic_years', 'id')->where('school_id', Tenant::id()), 'different:fromYearId'],
        ]);

        try {
            $run = Rollover::preview(AcademicYear::findOrFail($data['fromYearId']), AcademicYear::findOrFail($data['toYearId']), auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['rollover' => $e->getMessage()]);
        }

        return redirect()->route('sis.rollover.index', ['run' => $run->id]);
    }

    /** Bulk change of chosen actions and next sections for rows of a preview. */
    public function updateItems(Request $request)
    {
        $this->must('sis_rollover.apply');
        $run = RolloverRun::findOrFail($request->route('run'));
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:2000'],
            'ids.*' => ['integer'],
            'action' => ['nullable', 'string', 'in:'.implode(',', RolloverItem::ACTIONS)],
            'reason' => ['nullable', 'string', 'max:300'],
            'sectionId' => ['nullable', 'integer', Rule::exists('sections', 'id')->where('school_id', Tenant::id())->where('academic_year_id', $run->to_year_id)],
        ]);
        if (! in_array($run->status, ['preview', 'failed'], true)) {
            return back()->withErrors(['rollover' => __('sis_rollover.error_not_applicable')]);
        }

        $query = $run->items()->whereIn('id', $data['ids'])->whereIn('status', ['pending', 'failed']);
        $changes = array_filter(['chosen_action' => $data['action'] ?? null]);
        if (array_key_exists('sectionId', $data)) {
            $changes['next_section_id'] = $data['sectionId'];
        }
        $items = $query->get();
        if (! empty($data['action']) && $items->contains(fn (RolloverItem $i) => $i->proposed_action !== $data['action']) && blank($data['reason'] ?? null)) {
            return back()->withErrors(['reason' => __('sis_rollover.error_override_reason')]);
        }

        $n = 0;
        if ($changes) {
            DB::transaction(function () use ($items, $changes, $data, &$n) {
                foreach ($items as $item) {
                    $before = $item->only(['chosen_action', 'next_section_id']);
                    $item->update($changes);
                    if ($item->wasChanged()) {
                        $n++;
                        SisAudit::record('rollover.item.override', $item, $before, $item->only(['chosen_action', 'next_section_id'])
                            + ['reason' => $data['reason'] ?? null, 'proposed_action' => $item->proposed_action], 'ui', auth('web')->user());
                    }
                }
            });
        }

        return back()->with('success', __('sis_rollover.flash_updated', ['count' => $n]));
    }

    public function apply(Request $request)
    {
        $this->must('sis_rollover.apply');
        $run = RolloverRun::findOrFail($request->route('run'));
        try {
            $run = Rollover::apply($run, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['rollover' => $e->getMessage()]);
        }

        return redirect()->route('sis.rollover.index', ['run' => $run->id])
            ->with($run->status === 'failed' ? 'error' : 'success', __('sis_rollover.flash_'.$run->status));
    }

    public function retry(Request $request)
    {
        $this->must('sis_rollover.apply');
        $run = RolloverRun::findOrFail($request->route('run'));
        $ids = $request->validate(['ids' => ['nullable', 'array'], 'ids.*' => ['integer']])['ids'] ?? null;
        try {
            $run = Rollover::retry($run, auth('web')->user(), $ids);
        } catch (SisRuleException $e) {
            return back()->withErrors(['rollover' => $e->getMessage()]);
        }

        return redirect()->route('sis.rollover.index', ['run' => $run->id])
            ->with($run->status === 'failed' ? 'error' : 'success', __('sis_rollover.flash_'.$run->status));
    }

    public function stop(Request $request)
    {
        $this->must('sis_rollover.apply');
        $run = RolloverRun::findOrFail($request->route('run'));
        try {
            Rollover::stop($run, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['rollover' => $e->getMessage()]);
        }

        return redirect()->route('sis.rollover.index', ['run' => $run->id])->with('success', __('sis_rollover.flash_stopped'));
    }

    public function cancel(Request $request)
    {
        $this->must('sis_rollover.apply');
        $run = RolloverRun::findOrFail($request->route('run'));
        try {
            Rollover::cancel($run);
        } catch (SisRuleException $e) {
            return back()->withErrors(['rollover' => $e->getMessage()]);
        }

        return redirect()->route('sis.rollover.index', ['from' => $run->from_year_id, 'to' => $run->to_year_id])
            ->with('success', __('sis_rollover.flash_cancelled'));
    }

    /** Polled while a run is applying. */
    public function status(Request $request)
    {
        $this->must('sis_rollover.view');
        $run = RolloverRun::findOrFail($request->route('run'));

        return response()->json($this->runPayload($run));
    }

    public function results(Request $request): StreamedResponse
    {
        $this->must('sis_rollover.view');
        $run = RolloverRun::findOrFail($request->route('run'));

        return response()->streamDownload(function () use ($run) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['student_no', 'student', 'proposed', 'chosen', 'status', 'error']);
            $run->items()->with('student:id,student_no,first_name,last_name')->orderBy('id')->get()->each(function (RolloverItem $item) use ($out) {
                fputcsv($out, [
                    $item->student?->student_no, $item->student?->fullName(), $item->proposed_action,
                    $item->chosen_action, $item->status, $item->error,
                ]);
            });
            fclose($out);
        }, "rollover-{$run->id}-results.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function items(RolloverRun $run, Request $request): array
    {
        $q = trim((string) $request->query('q', ''));
        $rows = $run->items()
            ->with(['student:id,student_no,first_name,last_name,first_name_ar,last_name_ar', 'nextGrade:id,name', 'nextSection:id,name'])
            ->when($request->query('action'), fn ($b, $a) => $b->where('chosen_action', $a))
            ->when($request->query('grade'), function ($b, $g) {
                $b->whereIn('enrollment_id', \App\Models\Sis\Enrollment::where('grade_id', $g)->select('id'));
            })
            ->when($q !== '', fn ($b) => $b->whereHas('student', fn ($s) => $s->where('first_name', 'like', "%{$q}%")
                ->orWhere('last_name', 'like', "%{$q}%")->orWhere('student_no', 'like', "%{$q}%")))
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        return [
            'data' => $rows->getCollection()->map(fn (RolloverItem $i) => [
                'id' => $i->id,
                'studentId' => $i->student_id,
                'studentNo' => $i->student?->student_no,
                'studentName' => $i->student?->fullName(),
                'studentNameAr' => trim(($i->student?->first_name_ar ?? '').' '.($i->student?->last_name_ar ?? '')) ?: null,
                'proposedAction' => $i->proposed_action,
                'chosenAction' => $i->chosen_action,
                'nextGrade' => $i->nextGrade?->name,
                'nextGradeId' => $i->next_grade_id,
                'nextSectionId' => $i->next_section_id,
                'nextSection' => $i->nextSection?->name,
                'reason' => $i->reason,
                'status' => $i->status,
                'error' => $i->error,
            ])->values(),
            'links' => $rows->linkCollection()->toArray(),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ];
    }

    private function runPayload(RolloverRun $run): array
    {
        $counts = $run->items()->reorder()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'id' => $run->id,
            'status' => $run->status,
            'fromYear' => $this->yearPayload($run->fromYear),
            'toYear' => $this->yearPayload($run->toYear),
            'backupTaken' => $run->backup_path !== null,
            'appliedAt' => $run->applied_at?->toDateTimeString(),
            'updatedAt' => $run->updated_at?->toIso8601String(),
            'stale' => $run->status === 'applying' && (bool) $run->updated_at?->lt(now()->subMinutes(10)),
            'progress' => [
                'total' => (int) $counts->sum(),
                'done' => (int) ($counts['applied'] ?? 0),
                'failed' => (int) ($counts['failed'] ?? 0),
                'waiting' => (int) ($counts['pending'] ?? 0),
                'skipped' => (int) ($counts['skipped'] ?? 0),
            ],
        ];
    }

    private function yearPayload(?AcademicYear $year): ?array
    {
        return $year ? ['id' => $year->id, 'name' => $year->name, 'status' => $year->status] : null;
    }
}
