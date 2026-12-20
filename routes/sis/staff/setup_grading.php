<?php

use App\Http\Controllers\Sis\GradingController;
use Illuminate\Support\Facades\Route;

// SIS > Setup > Grading schemes. Served as /sis/setup/grading, named sis.setup.grading*.
Route::get('/setup/grading', [GradingController::class, 'index'])->name('setup.grading');
Route::post('/setup/grading', [GradingController::class, 'store'])->name('setup.grading.store');
Route::get('/setup/grading/{scheme}/edit', [GradingController::class, 'edit'])->name('setup.grading.edit');
Route::put('/setup/grading/{scheme}', [GradingController::class, 'update'])->name('setup.grading.update');
Route::get('/setup/grading/{scheme}/band', [GradingController::class, 'band'])->name('setup.grading.band');
