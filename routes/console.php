<?php

use App\Services\Seats;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => Seats::releaseExpired())->daily()->name('release-expired-seats');
