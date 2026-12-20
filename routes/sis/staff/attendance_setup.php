<?php

use App\Http\Controllers\Sis\AttendanceSetupController;
use Illuminate\Support\Facades\Route;

// SIS > Setup > Attendance codes and schemes. Served as /sis/setup/attendance-codes, named sis.setup.attendance_codes.
Route::get('/setup/attendance-codes', [AttendanceSetupController::class, 'index'])->name('setup.attendance_codes');
Route::post('/setup/attendance-codes', [AttendanceSetupController::class, 'store'])->name('setup.attendance_codes.store');
Route::put('/setup/attendance-codes/{code}', [AttendanceSetupController::class, 'update'])->name('setup.attendance_codes.update');
Route::put('/setup/attendance-schemes/{campus}', [AttendanceSetupController::class, 'scheme'])->name('setup.attendance_schemes.update');
Route::put('/setup/attendance-settings', [AttendanceSetupController::class, 'settings'])->name('setup.attendance_settings.update');
