<?php

use Illuminate\Support\Facades\Schedule;

// Phase 5 (SIS), family workflows: conference reminders for tomorrow, once a day in the morning.
Schedule::command('sis:family-reminders')->dailyAt('08:00')->name('sis-family-reminders')->withoutOverlapping();
