<?php

use Illuminate\Support\Facades\Schedule;

// Retention: archive old leavers, once a month, for schools with SIS on only (SIS-20).
Schedule::command('sis:retention')->monthlyOn(1, '02:00')->name('sis-retention');
