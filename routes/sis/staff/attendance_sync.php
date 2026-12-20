<?php

use App\Http\Controllers\Sis\AttendanceSyncController;
use Illuminate\Support\Facades\Route;

// Offline register sync from the phone register. Named sis.attendance.sync.
Route::post('/attendance/registers/{register}/sync', [AttendanceSyncController::class, 'sync'])->name('attendance.sync');
