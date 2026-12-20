<?php

use App\Http\Controllers\Sis\CountryController;
use Illuminate\Support\Facades\Route;

// SIS > Setup > Country rules and authority profiles. Served as /sis/setup/country, named sis.setup.country*.
Route::get('/setup/country', [CountryController::class, 'index'])->name('setup.country');
Route::post('/setup/country', [CountryController::class, 'store'])->name('setup.country.store');
Route::put('/setup/country/{profile}', [CountryController::class, 'update'])->name('setup.country.update');
