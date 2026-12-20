<?php

use App\Http\Controllers\Sis\FeesController;
use Illuminate\Support\Facades\Route;

// Manual fee reconciliation for a student (SIS-17). Served as /sis/fees/{student}/verify, named sis.fees.verify.
Route::post('/fees/{student}/verify', [FeesController::class, 'verify'])->name('fees.verify');
