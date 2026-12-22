<?php

use App\Models\SavedReport;
use App\Services\ReportSchedules;
use App\Models\ReportSchedule;
use App\Support\Tenant;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->school = makeSchool('rps');
    $this->session = ['school_id' => $this->school->id];
    $this->marketing = staffIn($this->school, 'Marketing manager');
    $this->finance = staffIn($this->school, 'Finance officer');
    $this->manager = staffIn($this->school, 'Admissions manager');
});

it('refuses payments and staff reports to a marketing manager', function () {
    foreach (['/reports?report=payments', '/reports?report=staff_performance', '/reports/payments/export'] as $url) {
        $this->actingAs($this->marketing)->withSession($this->session)->get($url)->assertForbidden();
    }
    $this->actingAs($this->marketing)->withSession($this->session)->get('/reports')
        ->assertInertia(fn (AssertableInertia $p) => $p->where('reports', fn ($r) => ! array_key_exists('payments', (array) $r) && ! array_key_exists('response_time', (array) $r)));
});

it('lets finance see payments and not the funnel', function () {
    $this->actingAs($this->finance)->withSession($this->session)->get('/reports')->assertInertia(fn (AssertableInertia $p) => $p->where('report', 'payments'));
    $this->actingAs($this->finance)->withSession($this->session)->get('/reports?report=funnel')->assertForbidden();
});

it('hides and refuses the payments dataset in the builder for a marketing manager', function () {
    $this->actingAs($this->marketing)->withSession($this->session)->get('/report-builder')
        ->assertInertia(fn (AssertableInertia $p) => $p->where('datasets', fn ($d) => ! collect($d)->pluck('key')->contains('payments')));
    $this->actingAs($this->marketing)->withSession($this->session)->get('/report-builder?dataset=payments&columns=method')->assertForbidden();
    $this->actingAs($this->marketing)->withSession($this->session)->get('/report-builder/csv?dataset=payments&columns=method')->assertForbidden();
    $this->actingAs($this->marketing)->withSession($this->session)->post('/report-builder/save', ['name' => 'P', 'dataset' => 'payments', 'columns' => 'method'])->assertForbidden();
});

it('switches off a schedule whose owner lost the dataset permission', function () {
    Tenant::set($this->school);
    $saved = SavedReport::create(['name' => 'Pay', 'dataset' => 'payments', 'definition' => ['dataset' => 'payments', 'columns' => ['method']]]);
    $schedule = ReportSchedule::create(['saved_report_id' => $saved->id, 'owner_id' => $this->marketing->id, 'frequency' => 'daily', 'time_of_day' => '08:00', 'format' => 'csv', 'recipients' => [$this->marketing->id], 'is_active' => true, 'next_run_at' => now()->subMinute()]);

    expect(ReportSchedules::run($schedule))->toBe(0);
    expect($schedule->fresh()->is_active)->toBeFalse();
    Tenant::clear();
});

it('needs reports.admissions.view for the government export', function () {
    $this->actingAs($this->finance)->withSession($this->session)->get('/reports/gov-export.csv')->assertForbidden();
});

it('keeps admissions and staff reports for the admissions manager but not payments', function () {
    $this->actingAs($this->manager)->withSession($this->session)->get('/reports?report=staff_performance')->assertOk();
    $this->actingAs($this->manager)->withSession($this->session)->get('/reports?report=funnel')->assertOk();
    $this->actingAs($this->manager)->withSession($this->session)->get('/reports?report=payments')->assertForbidden();
});
