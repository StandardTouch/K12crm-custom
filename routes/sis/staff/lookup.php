<?php

use App\Http\Controllers\Sis\LookupController;
use Illuminate\Support\Facades\Route;

// Type-ahead lookups for pickers. Served as /sis/lookup/*, named sis.lookup.*.
Route::get('/lookup/students', [LookupController::class, 'students'])->name('lookup.students');
Route::get('/lookup/staff', [LookupController::class, 'staff'])->name('lookup.staff');
