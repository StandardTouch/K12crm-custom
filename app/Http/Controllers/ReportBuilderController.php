<?php

namespace App\Http\Controllers;

use App\Support\XlsxWriter;
use App\Models\SavedReport;
use App\Services\AiReport;
use App\Services\GovExport;
use App\Services\ReportBuilder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Custom reports: pick a dataset, columns and filters, run it, save it, export CSV. */
class ReportBuilderController extends Controller
{
    private function mustDataset(string $dataset): void
    {
        $p = ReportBuilder::permissionFor($dataset);
        abort_if($p === null, 422, __('ui.report.unknown_dataset'));
        $this->must($p);
    }

    public function index(Request $request)
    {
        $this->must('reports.view');
        $allowed = ReportBuilder::allowedDatasets($request->user());
        $definition = $request->query('dataset') ? [
            'dataset' => $request->query('dataset'),
            'columns' => array_filter(explode(',', (string) $request->query('columns'))),
            'filters' => array_filter(collect(ReportBuilder::DATASETS[$request->query('dataset')][2] ?? [])
                ->mapWithKeys(fn ($col) => [$col => $request->query($col)])->all()),
        ] : null;

        if ($definition) {
            $this->mustDataset((string) $definition['dataset']);
        }

        return Inertia::render('Reports/Builder', [
            'datasets' => collect($allowed)->map(fn ($d, $k) => ['key' => $k, 'columns' => $d[1], 'filters' => $d[2]])->values(),
            'definition' => $definition,
            'result' => $definition ? (($request->query('scope') === 'group' && $request->user()?->can('group.view'))
                ? ReportBuilder::runForGroup($definition)
                : ReportBuilder::run($definition)) : null,
            'canGroup' => (bool) $request->user()?->can('group.view'),
            'scope' => $request->query('scope') === 'group' && $request->user()?->can('group.view') ? 'group' : 'school',
            'saved' => SavedReport::whereIn('dataset', array_keys($allowed))->orderBy('name')->get(['id', 'name', 'dataset']),
            'note' => $request->query('note'),
        ]);
    }

    public function save(Request $request)
    {
        $this->must('reports.view');
        $data = $request->validate(['name' => 'required|string|max:120', 'dataset' => 'required|string', 'columns' => 'required|string|max:500']);
        $this->mustDataset($data['dataset']);
        $definition = ['dataset' => $data['dataset'], 'columns' => array_values(array_filter(explode(',', $data['columns'])))];
        ReportBuilder::run($definition); // refuses an invalid definition before it is saved
        SavedReport::create(['name' => $data['name'], 'dataset' => $data['dataset'], 'definition' => $definition, 'created_by' => auth('web')->id()]);

        return $this->ok(__('ui.report.report_saved'));
    }

    /** Turns a plain question into a definition and opens it on the builder screen. */
    public function ask(Request $request)
    {
        $this->must('reports.view');
        $request->validate(['question' => 'required|string|max:200']);
        $found = AiReport::fromQuestion($request->string('question')->toString());
        if (!$found) {
            return redirect('/report-builder?'.http_build_query(['note' => 'I could not map that question to a report yet. Try asking about leads, applications, payments or tickets.']));
        }

        return redirect('/report-builder?'.http_build_query(AiReport::query($found) + ['note' => $found['explanation']]));
    }

    /** Enrolled students for government upload. Layout is pending confirmation. */
    public function govExport(Request $request): StreamedResponse
    {
        $this->must('reports.export');
        $this->must('reports.admissions.view');
        $result = GovExport::enrolled($request->integer('year') ?: null);

        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $result['headers']);
            foreach ($result['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'enrolled-students-format-to-confirm.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function csv(Request $request): StreamedResponse
    {
        $this->must('reports.export');
        $definition = [
            'dataset' => (string) $request->query('dataset'),
            'columns' => array_filter(explode(',', (string) $request->query('columns'))),
        ];
        $this->mustDataset($definition['dataset']);
        if ($request->query('scope') === 'group') {
            abort_unless($request->user()?->can('group.view'), 403);
            $result = ReportBuilder::runForGroup($definition);
        } else {
            $result = ReportBuilder::run($definition);
        }

        if ($request->query('format') === 'xlsx') {
            return response()->streamDownload(function () use ($result) {
                echo XlsxWriter::make($result['headers'], $result['rows'], 'Report');
            }, 'report.xlsx', ['Content-Type' => XlsxWriter::MIME]);
        }

        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Arabic opens correctly in Excel
            fputcsv($out, $result['headers']);
            foreach ($result['rows'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
