<?php

use App\Http\Controllers\Sis\AttendanceController;
use Illuminate\Support\Facades\Route;

// Attendance registers. Served as /sis/attendance (and /s/{school}/sis/attendance), named sis.attendance.*.
Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance.index');
Route::post('/attendance/remind', [AttendanceController::class, 'remind'])->name('attendance.remind');
Route::get('/attendance/register/{section}/{date}', [AttendanceController::class, 'register'])->name('attendance.register');
Route::get('/attendance/period/{group}/{period}/{date}', [AttendanceController::class, 'registerPeriod'])->name('attendance.period');
Route::get('/attendance/registers/{register}', [AttendanceController::class, 'show'])->name('attendance.show');
Route::put('/attendance/registers/{register}/marks', [AttendanceController::class, 'saveMarks'])->name('attendance.marks');
Route::post('/attendance/registers/{register}/submit', [AttendanceController::class, 'submit'])->name('attendance.submit');
