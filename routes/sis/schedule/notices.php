<?php

use Illuminate\Support\Facades\Schedule;

// Phase 5 (SIS), notices: send scheduled notices when their time comes.
Schedule::command('sis:send-notices')->everyMinute()->name('sis-send-notices')->withoutOverlapping();
