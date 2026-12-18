<?php

use App\Models\School;
use App\Services\Seats;
use App\Services\Tickets;
use App\Support\Tenant;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => Seats::releaseExpired())->daily()->name('release-expired-seats');

// Support SLA breaches: each school checked in its own context, every 15 minutes.
Schedule::call(function () {
    School::withoutGlobalScopes()->get()->each(function (School $school) {
        Tenant::set($school);
        Tickets::checkBreaches();
        Tenant::set(null);
    });
})->everyFifteenMinutes()->name('check-ticket-sla');
