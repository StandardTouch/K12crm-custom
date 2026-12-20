<?php

use App\Http\Controllers\Sis\Api\V1Controller;
use Illuminate\Support\Facades\Route;

// CRM-to-SIS API v1 (SIS-21). Served under /api/sis/v1, named api.sis.*, behind SisApiAuth and the sis-api rate limit.
Route::post('/handoffs', [V1Controller::class, 'handoff'])->name('handoffs.store');
Route::get('/students/{studentNo}', [V1Controller::class, 'student'])->name('students.show');
Route::get('/enrollments', [V1Controller::class, 'enrollments'])->name('enrollments.index');
