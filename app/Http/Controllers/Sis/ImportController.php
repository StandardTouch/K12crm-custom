<?php

namespace App\Http\Controllers\Sis;

use App\Http\Controllers\Controller;
use App\Jobs\Sis\RunImportBatch;
use App\Support\Tenant;
use App\Models\Sis\ImportBatch;
use App\Models\Sis\ImportRow;
use App\Services\Sis\Imports;
use App\Services\Sis\SisRuleException;
use App\Services\XlsxReader;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Migration and import wizard (SIS-19, screen 10). Registrars and admins (sis_import.run). */
class ImportController extends Controller
{
    public function index(Request $request)
    {
        $this->must('sis_import.run');

        $batch = $request->route('batch') ? ImportBatch::findOrFail($request->route('batch')) : null;

        return Inertia::render('Sis/Import/Wizard', [
            'types' => collect(Imports::TYPES)->map(fn (string $t) => [
                'key' => $t,
                'label' => __('sis_import.type.'.$t),
                'templateUrl' => route('sis.import.template', ['type' => $t]),
            ])->values(),
            'notBuilt' => [],
            'batches' => ImportBatch::orderByDesc('id')->limit(20)->get()->map(fn (ImportBatch $b) => $this->batchPayload($b))->values(),
            'batch' => $batch ? $this->batchPayload($batch) : null,
            'columns' => $batch ? $this->columns($batch) : [],
            'fields' => $batch ? $this->fields($batch->type) : [],
            'required' => $batch ? Imports::definitions()[$batch->type]['required'] : [],
            'preview' => $batch && $batch->status !== 'mapped' ? $this->previewPayload($batch, $request) : null,
            'dateFormats' => [
                ['key' => 'dmy', 'label' => 'DD/MM/YYYY', 'sample' => '04/05/2018'],
                ['key' => 'mdy', 'label' => 'MM/DD/YYYY', 'sample' => '05/04/2018'],
                ['key' => 'iso', 'label' => 'YYYY-MM-DD', 'sample' => '2018-05-04'],
            ],
        ]);
    }

    public function template(Request $request)
    {
        $this->must('sis_import.run');
        $type = (string) $request->route('type');
        abort_unless(in_array($type, Imports::TYPES, true), 404);
        $file = Imports::templateFile($type, $request->query('format') === 'csv' ? 'csv' : 'xlsx');

        return response($file['body'], 200, ['Content-Type' => $file['mime'], 'Content-Disposition' => 'attachment; filename="'.$file['name'].'"']);
    }

    public function store(Request $request)
    {
        $this->must('sis_import.run');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx'],
            'type' => ['required', 'string', 'in:'.implode(',', Imports::TYPES)],
            'dateFormat' => ['nullable', 'string', 'in:dmy,mdy,iso'],
        ]);

        try {
            $batch = Imports::upload($request->file('file'), $data['type'], $data['dateFormat'] ?? 'dmy', auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        } catch (\Throwable) {
            return back()->withErrors(['import' => __('sis_import.error_unreadable')]);
        }

        return redirect()->route('sis.import.show', ['batch' => $batch->id]);
    }

    public function mapping(Request $request)
    {
        $this->must('sis_import.run');
        $batch = ImportBatch::findOrFail($request->route('batch'));
        $data = $request->validate(['mapping' => ['required', 'array'], 'dateFormat' => ['nullable', 'in:dmy,mdy,iso']]);

        try {
            Imports::saveMapping($batch, array_map(fn ($v) => $v === '' ? null : $v, $data['mapping']));
            if (! empty($data['dateFormat'])) {
                $batch->forceFill(['date_format' => $data['dateFormat']])->save();
            }
        } catch (SisRuleException $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }

        return redirect()->route('sis.import.show', ['batch' => $batch->id]);
    }

    public function preview(Request $request)
    {
        $this->must('sis_import.run');
        $batch = ImportBatch::findOrFail($request->route('batch'));
        Imports::preview($batch);

        return redirect()->route('sis.import.show', ['batch' => $batch->id]);
    }

    public function choose(Request $request)
    {
        $this->must('sis_import.run');
        $row = ImportRow::where('batch_id', $request->route('batch'))->findOrFail($request->route('row'));
        $data = $request->validate(['choice' => ['required', 'in:create,skip']]);
        try {
            Imports::choose($row, $data['choice']);
        } catch (SisRuleException $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }

        return back();
    }

    public function run(Request $request)
    {
        $this->must('sis_import.run');
        $batch = ImportBatch::findOrFail($request->route('batch'));
        if ($batch->status !== 'previewed' && $batch->status !== 'failed' && $batch->status !== 'done') {
            return back()->withErrors(['import' => __('sis_import.error_preview_first')]);
        }
        $batch->forceFill(['status' => 'queued'])->save();
        RunImportBatch::dispatch(Tenant::id(), $batch->id, auth('web')->id());

        return redirect()->route('sis.import.show', ['batch' => $batch->id])->with('success', __('sis_import.flash_queued'));
    }

    public function undo(Request $request)
    {
        $this->must('sis_import.run');
        $batch = ImportBatch::findOrFail($request->route('batch'));
        try {
            $result = Imports::undo($batch, auth('web')->user());
        } catch (SisRuleException $e) {
            return back()->withErrors(['import' => $e->getMessage()]);
        }

        return redirect()->route('sis.import.show', ['batch' => $batch->id])->with('success', __('sis_import.flash_undone', ['count' => $result['undone'], 'blocked' => $result['blocked']]));
    }

    public function results(Request $request): StreamedResponse
    {
        $this->must('sis_import.run');
        $batch = ImportBatch::findOrFail($request->route('batch'));

        return response()->streamDownload(function () use ($batch) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['row', 'result', 'created_ids', 'error']);
            foreach (Imports::resultRows($batch) as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "import-{$batch->id}-results.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function batchPayload(ImportBatch $b): array
    {
        return [
            'id' => $b->id,
            'type' => $b->type,
            'typeLabel' => __('sis_import.type.'.$b->type),
            'fileName' => $b->file_name,
            'status' => $b->status,
            'rowCount' => $b->row_count,
            'totals' => $b->totals,
            'createdAt' => $b->created_at?->toDateTimeString(),
            'finishedAt' => $b->finished_at?->toDateTimeString(),
            'dateFormat' => $b->date_format,
            'canUndo' => Imports::canUndo($b),
        ];
    }

    /** Header row of the file plus the first data row, per column. */
    private function columns(ImportBatch $batch): array
    {
        [$headers, $rows] = Imports::parse($batch->file_path);

        return collect($headers)->map(fn ($h, $i) => [
            'index' => $i,
            'header' => $h,
            'sample' => collect($rows)->take(3)->pluck($i)->filter(fn ($v) => $v !== null && $v !== '')->values()->all(),
            'field' => ($batch->mapping ?? [])[(string) $i] ?? null,
        ])->values()->all();
    }

    private function fields(string $type): array
    {
        $required = Imports::definitions()[$type]['required'];

        return collect(Imports::definitions()[$type]['fields'])->map(fn ($def, $key) => [
            'key' => $key, 'label' => $def[0], 'required' => in_array($key, $required, true),
        ])->values()->all();
    }

    private function previewPayload(ImportBatch $batch, Request $request): array
    {
        $outcome = (string) $request->query('outcome', '');
        $rows = ImportRow::where('batch_id', $batch->id)
            ->when($outcome !== '', fn ($q) => $q->where('status', $outcome))
            ->orderBy('row_number')
            ->paginate(50)
            ->withQueryString();

        $counts = ImportRow::where('batch_id', $batch->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'counts' => $counts,
            'filter' => $outcome,
            'rows' => [
                'data' => $rows->getCollection()->map(fn (ImportRow $r) => [
                    'id' => $r->id,
                    'rowNumber' => $r->row_number,
                    'status' => $r->status,
                    'choice' => $r->choice,
                    'name' => trim(($r->data['first_name'] ?? '').' '.($r->data['last_name'] ?? '')) ?: ($r->data['guardian_name'] ?? $r->data['student_no'] ?? null),
                    'dob' => $r->data['date_of_birth'] ?? null,
                    'errors' => collect($r->errors ?? [])->pluck('message')->values(),
                    'candidates' => $r->candidates ?? [],
                    'createdIds' => Imports::publicIds($r->created_ids),
                ])->values(),
                'links' => $rows->linkCollection()->toArray(),
                'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
            ],
        ];
    }
}
