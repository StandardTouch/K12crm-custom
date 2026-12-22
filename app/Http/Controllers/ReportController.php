<?php

namespace App\Http\Controllers;

use App\Support\XlsxWriter;
use App\Models\Application;
use App\Services\AdmissionStages;
use App\Models\Campus;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\MarketingCampaign;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /** Eight fixed reports. CSV export for each. */
    public const REPORTS = [
        'inquiries_by_source' => 'Inquiries by source',
        'funnel' => 'Admissions funnel',
        'enrolment_by_grade' => 'Enrolment by grade and campus',
        'capacity' => 'Seat capacity use',
        'staff_performance' => 'Staff performance',
        'payments' => 'Payments collected',
        'applications' => 'All applications',
        'cost_per_enrolment' => 'Marketing cost per enrolment',
        'response_time' => 'Response time (working hours)',
    ];

    /** Each fixed report needs its own view permission: admissions, finance or staff. */
    public const REPORT_PERMISSIONS = [
        'inquiries_by_source' => 'reports.admissions.view', 'funnel' => 'reports.admissions.view', 'enrolment_by_grade' => 'reports.admissions.view',
        'capacity' => 'reports.admissions.view', 'applications' => 'reports.admissions.view', 'cost_per_enrolment' => 'reports.admissions.view',
        'payments' => 'reports.finance.view', 'staff_performance' => 'reports.staff.view', 'response_time' => 'reports.staff.view',
    ];

    private function allowedReports(): array
    {
        $u = auth('web')->user();

        return array_filter(self::REPORTS, fn ($label, $key) => (bool) $u?->can(self::REPORT_PERMISSIONS[$key]), ARRAY_FILTER_USE_BOTH);
    }

    public function index(Request $request)
    {
        $this->must('reports.view');
        $this->mustAny(['reports.admissions.view', 'reports.finance.view', 'reports.staff.view']);
        $allowed = $this->allowedReports();
        $report = $request->string('report', (string) array_key_first($allowed))->toString();
        abort_unless(isset(self::REPORTS[$report]), 404);
        $this->must(self::REPORT_PERMISSIONS[$report]);

        [$headers, $rows] = $this->build($report);

        return Inertia::render('Reports/Index', [
            'reports' => $allowed,
            'report' => $report,
            'headers' => $headers,
            'rows' => $rows,
            'canExport' => (bool) $request->user()?->can('reports.export'),
        ]);
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        $this->must('reports.export');
        abort_unless(isset(self::REPORTS[$report]), 404);
        $this->must(self::REPORT_PERMISSIONS[$report]);
        [$headers, $rows] = $this->build($report);

        if ($request->query('format') === 'xlsx') {
            return response()->streamDownload(function () use ($headers, $rows, $report) {
                echo XlsxWriter::make($headers, $rows, $report);
            }, $report.'-'.now()->format('Ymd').'.xlsx', ['Content-Type' => XlsxWriter::MIME]);
        }

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads Arabic correctly
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $report.'-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** One row per officer. Times are working hours from the inquiry to its first reply. */
    private static function responseTimeRows(): array
    {
        $weekend = \App\Services\ResponseTime::rules()['weekend'];
        $byOfficer = Inquiry::with('assignee:id,name')->get()->groupBy(fn ($i) => $i->assignee?->name ?? '—');

        return $byOfficer->map(function ($inquiries, $name) use ($weekend) {
            $times = $inquiries->whereNotNull('first_response_at')->map(fn ($i) => intdiv(
                \App\Services\ResponseTime::workingMinutes($i->created_at, $i->first_response_at, $weekend), 60))->sort()->values();
            $p90 = $times->isEmpty() ? '—' : $times[min($times->count() - 1, (int) ceil($times->count() * 0.9) - 1)];
            $median = $times->isEmpty() ? '—' : $times[intdiv($times->count(), 2)];

            return [
                $name, $times->count(), $median, $p90,
                $inquiries->whereNull('first_response_at')->count(),
                $inquiries->whereNotNull('overdue_level')->count(),
            ];
        })->values()->all();
    }

    private function build(string $report): array
    {
        $school = Tenant::school();

        return match ($report) {
            'inquiries_by_source' => [
                ['Source', 'Inquiries', 'Enrolled'],
                Inquiry::selectRaw('source, count(*) as n')->groupBy('source')->orderByDesc('n')->get()->map(fn ($r) => [
                    $r->source, $r->n, Inquiry::where('source', $r->source)->where('status', 'Enrolled')->count(),
                ])->all(),
            ],
            'funnel' => [
                ['Stage', 'Applications'],
                collect(AdmissionStages::columnKeys())->map(fn ($s) => [$s, Application::where('stage', $s)->count()])->all(),
            ],
            'enrolment_by_grade' => [
                ['Campus', 'Grade', 'Enrolled'],
                Campus::orderBy('name')->get()->flatMap(fn ($c) => Application::where('campus_id', $c->id)->where('stage', 'Enrolled')
                    ->with('grade')->get()->groupBy('grade.name')->map(fn ($g, $grade) => [$c->name, $grade, $g->count()])->values())->all(),
            ],
            'capacity' => [
                ['Campus', 'Grade', 'Max seats', 'Available', 'Used %'],
                \App\Models\SeatCapacity::with(['campus', 'grade'])->get()->map(fn ($c) => [
                    $c->campus->name, $c->grade->name, $c->max_seats, $c->availableSeats(),
                    $c->max_seats ? round(($c->max_seats - $c->availableSeats()) / $c->max_seats * 100) : 0,
                ])->all(),
            ],
            'response_time' => [
                ['Officer', 'Inquiries answered', 'Median (working hours)', '90th percentile', 'Still waiting', 'Overdue now'],
                self::responseTimeRows(),
            ],
            'staff_performance' => [
                ['Officer', 'Inquiries', 'Enrolled'],
                \App\Models\User::role(['Admissions officer', 'Admissions manager'])->orderBy('name')->get()->map(fn ($u) => [
                    $u->name, Inquiry::where('assignee_id', $u->id)->count(), Application::where('assignee_id', $u->id)->where('stage', 'Enrolled')->count(),
                ])->all(),
            ],
            'payments' => [
                ['Invoice', 'Method', 'Amount', 'Status', 'Date'],
                Payment::with('invoice')->latest()->get()->map(fn ($p) => [
                    $p->invoice->number, $p->method, $school->formatMoney($p->amount_minor), $p->status, $p->paid_at?->format('Y-m-d'),
                ])->all(),
            ],
            'applications' => [
                ['Ref', 'Student', 'Campus', 'Grade', 'Stage', 'Assignee'],
                Application::with(['student', 'campus', 'grade', 'assignee'])->get()->map(fn ($a) => [
                    $a->ref_no, $a->student->fullName(), $a->campus->name, $a->grade->name, $a->stage, $a->assignee?->name,
                ])->all(),
            ],
            'cost_per_enrolment' => [
                ['Campaign', 'Spend', 'Enrolled', 'Cost per enrolment'],
                MarketingCampaign::all()->map(function ($c) use ($school) {
                    $enrolled = Inquiry::where('utm_campaign', $c->name)->where('status', 'Enrolled')->count();

                    return [$c->name, $school->formatMoney($c->spend_minor), $enrolled, $enrolled ? $school->formatMoney((int) ($c->spend_minor / $enrolled)) : '-'];
                })->all(),
            ],
        };
    }
}
