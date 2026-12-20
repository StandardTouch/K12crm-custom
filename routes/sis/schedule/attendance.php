<?php

use Illuminate\Support\Facades\Schedule;

// Phase 5 (SIS), attendance: flag overdue registers and notify their teachers, every 15 minutes.
Schedule::command('sis:attendance-overdue')->everyFifteenMinutes()->name('sis-attendance-overdue')->withoutOverlapping();
