<?php

use App\Http\Controllers\Sis\AbsenceRequestController;
use App\Http\Controllers\Sis\AttendanceFollowUpController;
use Illuminate\Support\Facades\Route;

// Absence requests from parents and the follow-up list for unexplained absences. Named sis.attendance.*.
Route::get('/attendance/requests', [AbsenceRequestController::class, 'index'])->name('attendance.requests.index');
Route::post('/attendance/requests/{absenceRequest}/decide', [AbsenceRequestController::class, 'decide'])->name('attendance.requests.decide');
Route::get('/attendance/follow-ups', [AttendanceFollowUpController::class, 'index'])->name('attendance.follow_ups.index');
Route::post('/attendance/follow-ups/{mark}', [AttendanceFollowUpController::class, 'followUp'])->name('attendance.follow_ups.store');
