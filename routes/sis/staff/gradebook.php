<?php

use App\Http\Controllers\Sis\GradebookController;
use Illuminate\Support\Facades\Route;

// Gradebook (lane C). Served as /sis/gradebook (and /s/{school}/sis/gradebook), named sis.gradebook.*.
Route::get('/gradebook', [GradebookController::class, 'index'])->name('gradebook.index');
Route::post('/gradebook/assessments', [GradebookController::class, 'storeAssessment'])->name('gradebook.assessments.store');
Route::patch('/gradebook/assessments/{assessment}', [GradebookController::class, 'updateAssessment'])->name('gradebook.assessments.update');
Route::patch('/gradebook/assessments/{assessment}/scores', [GradebookController::class, 'saveScores'])->name('gradebook.scores.save');
Route::post('/gradebook/assessments/{assessment}/import', [GradebookController::class, 'import'])->name('gradebook.import');
Route::post('/gradebook/lock', [GradebookController::class, 'lock'])->name('gradebook.lock');
Route::post('/gradebook/unlock', [GradebookController::class, 'unlock'])->name('gradebook.unlock');
Route::post('/gradebook/scores/{score}/corrections', [GradebookController::class, 'requestCorrection'])->name('gradebook.corrections.store');
Route::post('/gradebook/corrections/{correction}/decide', [GradebookController::class, 'decideCorrection'])->name('gradebook.corrections.decide');
