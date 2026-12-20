<?php

use App\Http\Controllers\Sis\CalendarController;
use Illuminate\Support\Facades\Route;

// SIS > Setup > Calendar and bell schedules. Served as /sis/setup/calendar, named sis.setup.calendar*.
Route::get('/setup/calendar', [CalendarController::class, 'index'])->name('setup.calendar');
Route::post('/setup/calendar/days', [CalendarController::class, 'storeDays'])->name('setup.calendar.days.store');
Route::delete('/setup/calendar/days/{day}', [CalendarController::class, 'destroyDay'])->name('setup.calendar.days.destroy');
Route::post('/setup/calendar/seed', [CalendarController::class, 'seed'])->name('setup.calendar.seed');
Route::put('/setup/calendar/working-days', [CalendarController::class, 'workingDays'])->name('setup.calendar.working_days');
Route::post('/setup/calendar/schedules', [CalendarController::class, 'storeSchedule'])->name('setup.calendar.schedules.store');
Route::put('/setup/calendar/schedules/{schedule}', [CalendarController::class, 'updateSchedule'])->name('setup.calendar.schedules.update');
