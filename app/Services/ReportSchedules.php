<?php

namespace App\Services;

use App\Support\XlsxWriter;
use App\Models\ReportSchedule;
use App\Models\ReportScheduleRun;
use App\Models\SavedReport;
use App\Models\User;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\PermissionRegistrar;

/**
 * Scheduled saved reports. A run uses the owner's access: it stops if the owner no longer may export.
 * The file is kept in the school's private storage, and recipients get a signed link to it (7 days).
 * Only the school's own data is in a run, and the download needs a login with reports.export.
 */
class ReportSchedules
{
    public const FREQUENCIES = ['daily', 'weekly', 'monthly'];
    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    /**
     * The next time a schedule should run after $from, in the school's time zone (returned in UTC).
     * Searches day by day, which is fast enough for daily, weekly and monthly schedules.
     */
    public static function nextRun(string $frequency, ?int $dayOfWeek, ?int $dayOfMonth, string $time, Carbon $from, string $tz): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $time));
        $local = $from->copy()->setTimezone($tz);
        $start = $local->copy()->startOfDay();

        for ($i = 0; $i <= 400; $i++) {
            $day = $start->copy()->addDays($i);
            $matches = match ($frequency) {
                'weekly' => ($day->dayOfWeekIso - 1) === ($dayOfWeek ?? 0),
                // Day 29 to 31 run on the last day of shorter months.
                'monthly' => $day->day === min($dayOfMonth ?? 1, $day->daysInMonth),
                default => true,
            };
            if (! $matches) {
                continue;
            }
            $candidate = $day->copy()->setTime($h, $m);
            if ($candidate->gt($local)) {
                return $candidate->setTimezone('UTC');
            }
        }

        throw new \RuntimeException('No run time found for this schedule.');
    }

    /** Runs every schedule of the current school that is due. @return int runs made */
    public static function runDue(?Carbon $now = null): int
    {
        $now = ($now ?? now())->copy();
        $made = 0;

        ReportSchedule::where('is_active', true)->whereNotNull('next_run_at')->where('next_run_at', '<=', $now)
            ->get()->each(function (ReportSchedule $schedule) use ($now, &$made) {
                $made += self::run($schedule, $now);
            });

        return $made;
    }

    public static function run(ReportSchedule $schedule, ?Carbon $now = null): int
    {
        $now = ($now ?? now())->copy();
        $school = Tenant::school();

        // Move the next run on first, so a failure or a repeat run does not send twice.
        $schedule->update([
            'last_run_at' => $now,
            'next_run_at' => self::nextRun($schedule->frequency, $schedule->day_of_week, $schedule->day_of_month, $schedule->time_of_day, $now, $school->timezone),
        ]);

        $owner = User::find($schedule->owner_id);
        $saved = SavedReport::find($schedule->saved_report_id);
        if (! $owner || ! $saved || ! self::ownerMayExport($owner, (string) $saved->dataset)) {
            $schedule->update(['is_active' => false]);

            return 0;
        }

        $result = ReportBuilder::run($saved->definition);
        $contents = match ($schedule->format) {
            'pdf' => self::pdf($saved->name, $result),
            'xlsx' => XlsxWriter::make($result['headers'], $result['rows'], $saved->name),
            default => self::csv($result),
        };
        $path = 'reports/'.$school->id.'/'.$schedule->id.'-'.$now->format('YmdHis').'.'.$schedule->format;
        Storage::disk('local')->put($path, $contents);

        $run = ReportScheduleRun::create([
            'report_schedule_id' => $schedule->id, 'path' => $path, 'format' => $schedule->format, 'row_count' => count($result['rows']),
        ]);

        $link = URL::temporarySignedRoute('reports.runs.download', now()->addDays(7), ['school' => $school->slug, 'run' => $run->id]);
        $sent = 0;
        foreach (User::whereIn('id', $schedule->recipients ?? [])->get() as $recipient) {
            if (! $recipient->email) {
                continue;
            }
            $m = MessageTemplates::render('reports.scheduled.ready', ['report.name' => $saved->name, 'report.rows' => $run->row_count, 'report.link' => $link, 'school.name' => $school->name], [MessageTemplates::languageOf(null)]);
            $message = Messaging::send('email', null, $recipient->email, $m['subject'], $m['body'], "report:{$run->id}:{$recipient->id}", $owner->id, purpose: Messaging::TRANSACTIONAL);
            $sent += $message ? 1 : 0;
        }

        return $sent > 0 || $run ? 1 : 0;
    }

    private static function ownerMayExport(User $owner, string $dataset): bool
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(Tenant::id());
        $p = ReportBuilder::permissionFor($dataset);
        $ok = $owner->can('reports.export') && $owner->can('reports.view') && $p !== null && $owner->can($p);
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        return $ok;
    }

    private static function csv(array $result): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $result['headers']);
        foreach ($result['rows'] as $row) {
            fputcsv($out, $row);
        }
        rewind($out);

        return stream_get_contents($out);
    }

    private static function pdf(string $name, array $result): string
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.report', [
            'name' => $name, 'headers' => $result['headers'], 'rows' => $result['rows'],
            'school' => Tenant::school(), 'generated' => now()->format('d M Y H:i'),
            'fontPath' => resource_path('fonts/NotoNaskhArabic-Regular.ttf'),
        ])->setPaper('a4', 'landscape')->output();
    }
}
