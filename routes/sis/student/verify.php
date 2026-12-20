<?php

use App\Http\Controllers\Sis\VerifyController;
use Illuminate\Support\Facades\Route;

// Digital ID verification (SIS-38). Public, no login. Named student.verify, linked from the card QR code.
Route::get('/verify/{token}', [VerifyController::class, 'show'])->name('verify');
