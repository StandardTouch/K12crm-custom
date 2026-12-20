<?php

use Illuminate\Support\Facades\Schedule;

// Phase 5 (SIS), attendance: flag overdue registers every 15 minutes; absence alerts every 5 minutes
// (each school gets them once, at its own alert time, and only if its alerts are on).
Schedule::command('sis:attendance-overdue')->everyFifteenMinutes()->name('sis-attendance-overdue')->withoutOverlapping();
Schedule::command('sis:absence-alerts')->everyFiveMinutes()->name('sis-absence-alerts')->withoutOverlapping();
