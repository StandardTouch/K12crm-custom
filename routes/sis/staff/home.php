<?php

use App\Http\Controllers\Sis\HomeController;
use Illuminate\Support\Facades\Route;

// SIS home. Served as /sis and /s/{school}/sis, named sis.home.
Route::get('/', [HomeController::class, 'index'])->name('home');
