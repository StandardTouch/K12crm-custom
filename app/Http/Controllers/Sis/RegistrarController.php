<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\Grade;
use App\Models\Sis\AuthoritySubmission;
use App\Services\Sis\AuthoritySubmissions;
use App\Services\Sis\Authorities\AuthorityLayout;
use App\Services\Sis\CountryRules;
use App\Services\Sis\Registrar;
use App\Support\Tenant;
use Illuminate\Validation\Rule;
use App\Services\Sis\SisExportLog;
use App\Services\Sis\SisRuleException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Registrar reports, exports and authority files (SIS-18). */
class RegistrarController extends Controller
{
    private const TABS = ['register', 'attendance', 'withdrawals', 'checks', 'authority', 'exports'];

    public function index(Request $request)
    {
        $this->must('sis_registrar.view');

        $tab = in_array($request->query('tab'), self::TABS, true) ? (string) $request->query('tab') : 'register';
        $date = Carbon::parse($request->query('date', today()->toDateString()));
        $from = Carbon::parse($request->query('from', today()->startOfMonth()->toDateString()));
        $to = Carbon::parse($request->query('to', today()->toDateString()));
        $campus = $request->query('campus') ? (int) $request->query('campus') : null;
        $grade = $request->query('grade') ? (int) $request->query('grade') : null;
        $by = $request->query('by') === 'grade' ? 'grade' : 'student';

        $props = [
            'tab' => $tab,
            'tabs' => self::TABS,
            'filters' => ['date' => $date->toDateString(), 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'campus' => $campus, 'grade' => $grade, 'by' => $by],
            'campuses' => Campus::orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'grades' => Grade::orderBy('sort_order')->get(['id', 'name'])->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values(),
            'authorities' => collect(CountryRules::registrarAuthorities(Tenant::school()))
                ->map(fn ($a) => ['key' => $a, 'label' => AuthorityLayout::for($a)->label()])->values(),
            'can' => [
                'export' => (bool) auth('web')->user()?->can('sis_registrar.export'),
                'edit' => (bool) auth('web')->user()?->can('sis_registrar.edit'),
            ],
            'campusTotals' => Registrar::campusTotals($date),
        ];

        $props['register'] = $tab === 'register' ? Registrar::register($date, $campus, $grade) : null;
        $props['attendance'] = $tab === 'attendance' ? Registrar::attendance($from, $to, $by, $campus) : null;
        $props['withdrawals'] = $tab === 'withdrawals' ? Registrar::withdrawals($from, $to) : null;
        $props['checks'] = $tab === 'checks' ? Registrar::requiredFieldChecks($campus) : null;
        $props['submissions'] = $tab === 'authority' ? AuthoritySubmission::with('campus:id,name', 'reconciler:id,name')
            ->orderByDesc('id')->limit(40)->get()->map(fn (AuthoritySubmission $s) => $this->submissionPayload($s))->values() : null;

        return Inertia::render('Sis/Registrar/Index', $props);
    }

    /** Restricted export: needs sis_registrar.export and a reason, which is logged with the file. */
    public function export(Request $request): StreamedResponse
    {
        $this->must('sis_registrar.export');
        $data = $request->validate([
            'type' => ['required', 'in:register,attendance,withdrawals'],
            'reason' => ['required', 'string', 'min:5', 'max:300'],
            'date' => ['nullable', 'date'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'campus' => ['nullable', 'integer'],
            'grade' => ['nullable', 'integer'],
            'by' => ['nullable', 'in:student,grade'],
        ], ['reason.required' => __('sis_registrar.error_export_reason'), 'reason.min' => __('sis_registrar.error_export_reason')]);

        $date = Carbon::parse($data['date'] ?? today()->toDateString());
        $from = Carbon::parse($data['from'] ?? today()->startOfMonth()->toDateString());
        $to = Carbon::parse($data['to'] ?? today()->toDateString());
        $campus = $data['campus'] ?? null;

        [$headers, $rows] = match ($data['type']) {
            'register' => $this->registerRows(Registrar::register($date, $campus, $data['grade'] ?? null)),
            'attendance' => [
                ['key', 'student_no', 'name', 'total', 'present', 'absent', 'percent'],
                collect(Registrar::attendance($from, $to, $data['by'] ?? 'student', $campus))
                    ->map(fn ($r) => [$r['key'], $r['studentNo'], $r['name'], $r['total'], $r['present'], $r['absent'], $r['percent']])->all(),
            ],
            'withdrawals' => [
                ['date', 'type', 'student_no', 'name', 'reason', 'leaving_letter'],
                collect(Registrar::withdrawals($from, $to))
                    ->map(fn ($r) => [$r['date'], $r['type'], $r['studentNo'], $r['name'], $r['reason'], $r['leavingLetter'] ? 'yes' : 'no'])->all(),
            ],
        };

        SisExportLog::record('registrar.'.$data['type'], $data['reason'], count($rows), ['filters' => collect($data)->except('reason')->all()], auth('web')->user());

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "registrar-{$data['type']}-".now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: list<string>, 1: list<list<mixed>>} */
    private function registerRows(array $register): array
    {
        return [
            ['student_no', 'name', 'campus', 'grade', 'starts_on', 'internal_status', 'authority_status', 'authority_ref'],
            collect($register['rows'])->map(fn ($r) => [$r['studentNo'], $r['name'], $r['campus'], $r['grade'], $r['startsOn'], $r['internalStatus'], $r['authorityStatus'], $r['authorityRef']])->all(),
        ];
    }

    /** Generates the file for one authority and campus. Needs sis_registrar.edit. */
    public function generate(Request $request)
    {
        $this->must('sis_registrar.edit');
        $data = $request->validate([
            'authority' => ['required', Rule::in(CountryRules::registrarAuthorities(Tenant::school()))],
            'campusId' => ['nullable', 'integer'],
            'enrollmentIds' => ['nullable', 'array', 'max:5000'],
            'enrollmentIds.*' => ['integer'],
        ]);

        try {
            $result = AuthoritySubmissions::generate($data['authority'], $data['campusId'] ?? null, $data['enrollmentIds'] ?? null, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['authority' => $e->getMessage()]);
        }

        return redirect()->route('sis.registrar.index', ['tab' => 'authority'])
            ->with('success', __('sis_registrar.flash_generated', ['rows' => $result['submission']->row_count, 'skipped' => $result['skipped']]));
    }

    public function download(Request $request)
    {
        $this->must('sis_registrar.export');
        $submission = AuthoritySubmission::findOrFail($request->route('submission'));
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.required' => __('sis_registrar.error_export_reason'), 'reason.min' => __('sis_registrar.error_export_reason')]);
        SisExportLog::record('authority.file', $data['reason'], $submission->row_count, ['submission' => $submission->id, 'authority' => $submission->authority], auth('web')->user());

        return response()->download($submission->file_path, "{$submission->authority}-{$submission->id}.csv");
    }

    public function outcome(Request $request)
    {
        $this->must('sis_registrar.edit');
        $submission = AuthoritySubmission::findOrFail($request->route('submission'));
        $data = $request->validate([
            'status' => ['required', 'in:accepted,rejected,needs_correction'],
            'ref' => ['nullable', 'string', 'max:120'],
            'outcome' => ['nullable', 'string', 'max:2000'],
            'discrepancy' => ['nullable', 'required_if:status,rejected,needs_correction', 'string', 'max:2000'],
            'rejected_numbers' => ['nullable', 'string', 'max:20000'],
        ], ['discrepancy.required_if' => __('sis_registrar.error_reason_needed')]);
        $numbers = $data['status'] === 'accepted' ? [] : preg_split('/[\s,;]+/', trim($data['rejected_numbers'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $match = $numbers ? AuthoritySubmissions::matchRejected($submission, $numbers) : null;
        // A list with no known number must not fall back to rejecting the whole file.
        if ($match && $match['ids'] === []) {
            return back()->withErrors(['authority' => __('sis_registrar.error_no_numbers_matched')]);
        }
        try {
            AuthoritySubmissions::recordOutcome($submission, $data['status'], $data['ref'] ?? null, $data['outcome'] ?? null, $data['discrepancy'] ?? null, auth('web')->user(), $match['ids'] ?? null);
        } catch (SisRuleException $e) {
            return back()->withErrors(['authority' => $e->getMessage()]);
        }

        $message = $match && $match['unknown']
            ? __('sis_registrar.flash_outcome_partial', ['count' => count($match['ids']), 'unknown' => implode(', ', array_slice($match['unknown'], 0, 20))])
            : __('sis_registrar.flash_outcome');

        return redirect()->route('sis.registrar.index', ['tab' => 'authority'])->with('success', $message);
    }

    public function reconcile(Request $request)
    {
        $this->must('sis_registrar.edit');
        $submission = AuthoritySubmission::findOrFail($request->route('submission'));
        $data = $request->validate(['note' => ['required', 'string', 'min:3', 'max:2000']]);
        try {
            AuthoritySubmissions::reconcile($submission, $data['note'], auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['authority' => $e->getMessage()]);
        }

        return redirect()->route('sis.registrar.index', ['tab' => 'authority'])->with('success', __('sis_registrar.flash_reconciled'));
    }

    private function submissionPayload(AuthoritySubmission $s): array
    {
        return [
            'id' => $s->id,
            'authority' => $s->authority,
            'campus' => $s->campus?->name,
            'formatVersion' => $s->format_version,
            'rowCount' => $s->row_count,
            'status' => $s->status,
            'ref' => $s->ref,
            'outcome' => $s->outcome,
            'discrepancy' => $s->discrepancy,
            'skipped' => $s->skipped_rows,
            'rejectedCount' => is_array($s->rejected_enrollment_ids) ? count($s->rejected_enrollment_ids) : null,
            'reconciliationNote' => $s->reconciliation_note,
            'reconciledBy' => $s->reconciler?->name,
            'reconciledAt' => $s->reconciled_at?->toDateTimeString(),
            'createdAt' => $s->created_at?->toDateTimeString(),
        ];
    }
}
