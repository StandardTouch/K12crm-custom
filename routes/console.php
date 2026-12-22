<?php

use App\Models\School;
use App\Models\WorkflowRun;
use App\Services\Automation;
use App\Services\Fees;
use App\Services\Offers;
use App\Services\Seats;
use App\Services\Tickets;
use App\Support\Tenant;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => Seats::releaseExpiredForAllSchools())->daily()->name('release-expired-seats');

// Support SLA breaches: each school checked in its own context, every 15 minutes.
Schedule::call(function () {
    School::withoutGlobalScopes()->where('crm_enabled', true)->get()->each(function (School $school) {
        Tenant::set($school);
        Tickets::checkBreaches();
        Tenant::set(null);
    });
})->everyFifteenMinutes()->name('check-ticket-sla');

// Offers, instalments and reminders. Each school is handled in its own context.
Schedule::call(function () {
    School::withoutGlobalScopes()->where('crm_enabled', true)->get()->each(function (School $school) {
        Tenant::set($school);
        Offers::expireDue();
        Offers::sendReminders();
        Fees::markOverdue();
        Tenant::set(null);
    });
})->dailyAt('07:00')->name('offers-and-fees-daily');

// Workflow runs parked on a wait step, resumed when their time has come (checked every 5 minutes).
Schedule::call(function () {
    WorkflowRun::withoutGlobalScopes()->where('status', 'Waiting')->where('resume_at', '<=', now())->get()->each(function (WorkflowRun $run) {
        $runSchool = School::withoutGlobalScopes()->find($run->school_id);
        if (! $runSchool?->crm_enabled) {
            return;
        }
        Tenant::set($runSchool);
        Automation::resume($run);
        Tenant::set(null);
    });
})->everyFiveMinutes()->name('resume-workflow-waits');

Schedule::command('appointments:remind')->everyFifteenMinutes()->name('appointment-reminders');
Schedule::command('references:remind')->dailyAt('08:00')->name('reference-reminders');
Schedule::command('payments:remind')->dailyAt('08:00')->name('payment-reminders');
Schedule::command('payments:reconcile')->dailyAt('07:30')->name('payment-reconciliation');
Schedule::command('documents:expiry')->dailyAt('07:00')->name('document-expiry');
Schedule::command('inquiries:overdue')->everyFifteenMinutes()->name('check-overdue-inquiries');

Schedule::command('marketing:send-broadcasts')->everyFiveMinutes()->name('marketing-broadcasts')->withoutOverlapping();
Schedule::command('reports:send')->everyFifteenMinutes()->name('report-schedules');
Schedule::command('alerts:check')->everyFifteenMinutes()->name('alerts-check');
Schedule::command('calendar:sync')->everyFifteenMinutes()->name('calendar-sync');
Schedule::command('forecast:snapshot')->dailyAt('01:30')->name('forecast-snapshot');
Schedule::command('forecast:backtest')->dailyAt('02:00')->name('forecast-backtest');

// Phase 5 (SIS) scheduled jobs: routes/sis/schedule/*.php. Each job only processes schools with SIS on.
foreach (glob(base_path('routes/sis/schedule/*.php')) as $f) {
    require $f;
}
