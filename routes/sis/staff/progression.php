<?php

use App\Http\Controllers\Sis\ProgressionController;
use Illuminate\Support\Facades\Route;

// Progression (lane C). Served as /sis/progression (and /s/{school}/sis/progression), named sis.progression.*.
Route::get('/progression', [ProgressionController::class, 'index'])->name('progression.index');
Route::post('/progression/windows', [ProgressionController::class, 'storeWindow'])->name('progression.windows.store');
Route::post('/progression/requirements', [ProgressionController::class, 'storeRequirement'])->name('progression.requirements.store');
Route::post('/progression/prerequisites', [ProgressionController::class, 'storePrerequisite'])->name('progression.prerequisites.store');
Route::delete('/progression/windows/{window}', [ProgressionController::class, 'destroyWindow'])->name('progression.windows.destroy');
Route::delete('/progression/requirements/{requirement}', [ProgressionController::class, 'destroyRequirement'])->name('progression.requirements.destroy');
Route::delete('/progression/prerequisites/{prerequisite}', [ProgressionController::class, 'destroyPrerequisite'])->name('progression.prerequisites.destroy');
Route::post('/progression/choices', [ProgressionController::class, 'storeChoice'])->name('progression.choices.store');
Route::post('/progression/targets', [ProgressionController::class, 'storeTarget'])->name('progression.targets.store');
Route::post('/progression/interventions', [ProgressionController::class, 'storeIntervention'])->name('progression.interventions.store');
Route::patch('/progression/interventions/{intervention}', [ProgressionController::class, 'updateIntervention'])->name('progression.interventions.update');
