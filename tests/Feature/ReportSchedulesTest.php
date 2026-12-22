<?php

use App\Models\ReportSchedule;
use App\Models\ReportScheduleRun;
use App\Models\SavedReport;
use App\Models\Message;
use App\Models\Inquiry;
use App\Services\ReportSchedules;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    Storage::fake('local');
    $this->school = makeSchool('schedules');
    $this->other = makeSchool('schedules-other');
    $this->admin = staffIn($this->school, 'School administrator', 'admin@schedules.test');
    $this->finance = staffIn($this->school, 'Finance officer', 'fin@schedules.test');
    $this->manager = staffIn($this->school, 'Admissions manager', 'mgr@schedules.test');
    $this->session = ['school_id' => $this->school->id];

    Tenant::set($this->school);
    Inquiry::create(['parent_name' => 'S1', 'child_name' => 'S1', 'ref_no' => 'INQ-S1', 'source' => 'Website']);
    $this->saved = SavedReport::create(['name' => 'Leads', 'dataset' => 'inquiries', 'definition' => ['dataset' => 'inquiries', 'columns' => ['ref_no', 'source']]]);
    Tenant::clear();
});

it('works out the next run for daily, weekly and monthly schedules in the school time zone', function () {
    $tz = 'Asia/Dubai'; // UTC+4
    // Monday 11 Jan 2027 at 09:00 Dubai (05:00 UTC), asking after 08:00 the same day.
    $after = Carbon::parse('2027-01-11 05:00', 'UTC');

    expect(ReportSchedules::nextRun('daily', null, null, '08:00', $after, $tz)->toDateTimeString())->toBe('2027-01-12 04:00:00')
        ->and(ReportSchedules::nextRun('weekly', 0, null, '08:00', $after, $tz)->toDateTimeString())->toBe('2027-01-18 04:00:00')
        ->and(ReportSchedules::nextRun('weekly', 1, null, '10:00', $after, $tz)->toDateTimeString())->toBe('2027-01-12 06:00:00')
        ->and(ReportSchedules::nextRun('monthly', null, 15, '08:00', $after, $tz)->toDateTimeString())->toBe('2027-01-15 04:00:00');
});

it('runs a month-end schedule on the last day of a shorter month', function () {
    $from = Carbon::parse('2027-01-31 10:00', 'UTC');
    $next = ReportSchedules::nextRun('monthly', null, 31, '08:00', $from, 'UTC');

    expect($next->toDateString())->toBe('2027-02-28');
});

it('sends a due report once, with a signed link, and moves the schedule on', function () {
    Tenant::set($this->school);
    $schedule = ReportSchedule::create([
        'saved_report_id' => $this->saved->id, 'owner_id' => $this->admin->id, 'frequency' => 'daily', 'time_of_day' => '08:00',
        'format' => 'csv', 'recipients' => [$this->finance->id], 'is_active' => true,
        'next_run_at' => Carbon::parse('2027-01-11 04:00', 'UTC'),
    ]);
    $now = Carbon::parse('2027-01-11 05:00', 'UTC');

    expect(ReportSchedules::runDue($now))->toBe(1)
        ->and(ReportSchedules::runDue($now))->toBe(0)
        ->and(ReportScheduleRun::count())->toBe(1)
        ->and(Message::where('channel', 'email')->count())->toBe(1);

    $run = ReportScheduleRun::first();
    Storage::disk('local')->assertExists($run->path);
    expect(Storage::disk('local')->get($run->path))->toContain('ref_no');
    expect($schedule->fresh()->next_run_at->toDateTimeString())->toBe('2027-01-12 04:00:00');
    Tenant::clear();
});

it('stops a schedule whose owner can no longer export', function () {
    Tenant::set($this->school);
    $schedule = ReportSchedule::create([
        'saved_report_id' => $this->saved->id, 'owner_id' => $this->finance->id, 'frequency' => 'daily', 'time_of_day' => '08:00',
        'format' => 'csv', 'recipients' => [$this->admin->id], 'is_active' => true,
        'next_run_at' => Carbon::parse('2027-01-11 04:00', 'UTC'),
    ]);
    $this->finance->roles()->detach();
    $this->finance->syncPermissions([]);

    ReportSchedules::runDue(Carbon::parse('2027-01-11 05:00', 'UTC'));

    expect($schedule->fresh()->is_active)->toBeFalse()
        ->and(ReportScheduleRun::count())->toBe(0);
    Tenant::clear();
});

it('downloads a run only with a signed link, a login and reports.export', function () {
    Tenant::set($this->school);
    $schedule = ReportSchedule::create([
        'saved_report_id' => $this->saved->id, 'owner_id' => $this->admin->id, 'frequency' => 'daily', 'time_of_day' => '08:00',
        'format' => 'csv', 'recipients' => [$this->finance->id], 'is_active' => true, 'next_run_at' => now()->addDay(),
    ]);
    Storage::disk('local')->put('reports/x.csv', "ref_no\nINQ-S1\n");
    $run = ReportScheduleRun::create(['report_schedule_id' => $schedule->id, 'path' => 'reports/x.csv', 'format' => 'csv', 'row_count' => 1]);
    Tenant::clear();

    $signed = URL::temporarySignedRoute('reports.runs.download', now()->addDays(7), ['school' => $this->school->slug, 'run' => $run->id]);
    $this->get($signed)->assertRedirect(); // not logged in
    $this->actingAs($this->manager)->withSession($this->session)->get($signed)->assertOk();
    $this->actingAs($this->manager)->withSession($this->session)
        ->get('/s/'.$this->school->slug.'/reports/runs/'.$run->id.'/download')->assertForbidden(); // unsigned link
    $this->actingAs($this->finance)->withSession($this->session)->get($signed)->assertForbidden();
});

it('needs reports.schedule to create a schedule, and only staff who can view reports can receive one', function () {
    $this->actingAs($this->finance)->withSession($this->session)
        ->post('/reports/schedules', [
            'saved_report_id' => $this->saved->id, 'frequency' => 'daily', 'time_of_day' => '08:00', 'format' => 'csv',
            'recipients' => [$this->admin->id],
        ])->assertForbidden();

    $this->actingAs($this->admin)->withSession($this->session)
        ->post('/reports/schedules', [
            'saved_report_id' => $this->saved->id, 'frequency' => 'weekly', 'day_of_week' => 0, 'time_of_day' => '08:00', 'format' => 'pdf',
            'recipients' => [$this->admin->id],
        ])->assertRedirect();

    Tenant::set($this->school);
    expect(ReportSchedule::count())->toBe(1)
        ->and(ReportSchedule::first()->format)->toBe('pdf');
    Tenant::clear();
});
