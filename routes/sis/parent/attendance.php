<?php

use App\Http\Controllers\Sis\FamilyAttendanceController;
use Illuminate\Support\Facades\Route;

// Parent: ask the school that a child is away. Served as /parent/sis/children/{student}/absence-requests.
Route::post('/children/{student}/absence-requests', [FamilyAttendanceController::class, 'store'])->name('attendance.request');
