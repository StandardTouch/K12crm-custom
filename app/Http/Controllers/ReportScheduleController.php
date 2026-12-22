<?php

namespace App\Http\Controllers;

use App\Support\XlsxWriter;
use App\Models\ReportSchedule;
use App\Models\ReportScheduleRun;
use App\Models\SavedReport;
use App\Models\User;
use App\Services\ReportSchedules;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Rules\SchoolExists;

class ReportScheduleController extends Controller
{
    public function index()
    {
        $this->must('reports.schedule');
        $school = Tenant::school();

        return Inertia::render('Reports/Schedules', [
            'schedules' => ReportSchedule::with('savedReport')->orderBy('id')->get()->map(fn ($s) => [
                'id' => $s->id, 'report' => $s->savedReport?->name, 'frequency' => $s->frequency,
                'when' => trim(($s->frequency === 'weekly' ? ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$s->day_of_week] : '')
                    .($s->frequency === 'monthly' ? 'day '.$s->day_of_month : '').' at '.$s->time_of_day),
                'format' => strtoupper($s->format), 'recipients' => count($s->recipients ?? []),
                'next' => $s->next_run_at?->setTimezone($school->timezone)->format('d M Y H:i'),
                'last' => $s->last_run_at?->setTimezone($school->timezone)->format('d M Y H:i'),
                'active' => $s->is_active,
                'runs' => $s->runs()->latest('id')->limit(5)->get()->map(fn ($r) => ['id' => $r->id, 'at' => $r->created_at->setTimezone($school->timezone)->format('d M Y H:i'), 'rows' => $r->row_count]),
            ]),
            'reports' => SavedReport::orderBy('name')->get(['id', 'name']),
            'staff' => $this->recipientOptions(),
            'frequencies' => ReportSchedules::FREQUENCIES,
            'formats' => ReportSchedules::FORMATS,
        ]);
    }

    public function store(Request $request)
    {
        $this->must('reports.schedule');
        $data = $request->validate([
            'saved_report_id' => ['required', 'integer', new SchoolExists('saved_reports')],
            'frequency' => 'required|in:'.implode(',', ReportSchedules::FREQUENCIES),
            'day_of_week' => 'nullable|integer|between:0,6',
            'day_of_month' => 'nullable|integer|between:1,31',
            'time_of_day' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'format' => 'required|in:'.implode(',', ReportSchedules::FORMATS),
            'recipients' => 'required|array|min:1',
            'recipients.*' => 'integer',
        ]);

        $saved = SavedReport::findOrFail($data['saved_report_id']);
        $p = \App\Services\ReportBuilder::permissionFor((string) $saved->dataset);
        abort_if($p === null, 422);
        $this->must($p);

        $allowed = $this->recipientOptions($p)->pluck('id')->all();
        $recipients = array_values(array_intersect($data['recipients'], $allowed));
        abort_unless($recipients, 422, __('ui.schedules.pick_at_least_one_staff'));

        $dayOfWeek = $data['frequency'] === 'weekly' ? (int) ($data['day_of_week'] ?? 0) : null;
        $dayOfMonth = $data['frequency'] === 'monthly' ? (int) ($data['day_of_month'] ?? 1) : null;
        $school = Tenant::school();

        ReportSchedule::create([
            'saved_report_id' => $data['saved_report_id'], 'owner_id' => $request->user()->id,
            'frequency' => $data['frequency'], 'day_of_week' => $dayOfWeek, 'day_of_month' => $dayOfMonth,
            'time_of_day' => $data['time_of_day'], 'format' => $data['format'], 'recipients' => $recipients,
            'is_active' => true,
            'next_run_at' => ReportSchedules::nextRun($data['frequency'], $dayOfWeek, $dayOfMonth, $data['time_of_day'], now(), $school->timezone),
        ]);

        return back()->with('success', __('ui.schedules.schedule_saved'));
    }

    public function toggle(ReportSchedule $schedule)
    {
        $this->must('reports.schedule');
        $schedule->update(['is_active' => ! $schedule->is_active]);

        return back()->with('success', __($schedule->is_active ? 'ui.schedules.schedule_on' : 'ui.schedules.schedule_paused'));
    }

    public function destroy(ReportSchedule $schedule)
    {
        $this->must('reports.schedule');
        $schedule->delete();

        return back()->with('success', __('ui.schedules.schedule_removed'));
    }

    /** Downloads a run's file. Needs a login with reports.export, and the run must be in this school. */
    public function download(Request $request): StreamedResponse
    {
        $this->must('reports.export');
        // Read by name: the prefixed route also carries {school}, and positional binding mixed them up.
        $run = ReportScheduleRun::findOrFail($request->route('run'));
        $schedule = ReportSchedule::with('savedReport')->find($run->report_schedule_id);
        $p = \App\Services\ReportBuilder::permissionFor((string) $schedule?->savedReport?->dataset);
        abort_if($p === null, 404);
        $this->must($p);
        abort_unless(Storage::disk('local')->exists($run->path), 404);

        $name = basename($run->path);

        return response()->streamDownload(function () use ($run) {
            echo Storage::disk('local')->get($run->path);
        }, $name, ['Content-Type' => match ($run->format) {
            'pdf' => 'application/pdf',
            'xlsx' => XlsxWriter::MIME,
            default => 'text/csv; charset=UTF-8',
        }]);
    }

    /** Staff in this school who can view reports (recipients must be able to open the file). */
    private function recipientOptions(?string $datasetPermission = null)
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(Tenant::id());
        $users = User::query()->staffOf(Tenant::id())->orderBy('users.name')->get(['users.id', 'users.name', 'users.email'])->filter(fn ($u) => $u->can('reports.view') && ($datasetPermission === null || $u->can($datasetPermission)))->values();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        return $users;
    }
}
