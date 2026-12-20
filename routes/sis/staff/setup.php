<?php

use App\Http\Controllers\Sis\SetupController;
use Illuminate\Support\Facades\Route;

// SIS > Setup. Served as /sis/setup (and under /s/{school}), named sis.setup.*.
Route::get('/setup', [SetupController::class, 'index'])->name('setup.index');
Route::get('/setup/years', [SetupController::class, 'years'])->name('setup.years');
Route::get('/setup/years/create', [SetupController::class, 'createYear'])->name('setup.years.create');
Route::post('/setup/years', [SetupController::class, 'storeYear'])->name('setup.years.store');
Route::get('/setup/years/{year}/edit', [SetupController::class, 'editYear'])->name('setup.years.edit');
Route::put('/setup/years/{year}', [SetupController::class, 'updateYear'])->name('setup.years.update');
