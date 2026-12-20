<?php

use App\Http\Controllers\Sis\ExamsController;
use Illuminate\Support\Facades\Route;

// SIS > Exams (lane A). Served as /sis/exams, named sis.exams.*.
Route::get('/exams', [ExamsController::class, 'index'])->name('exams.index');
Route::post('/exams/sessions', [ExamsController::class, 'storeSession'])->name('exams.sessions.store');
Route::put('/exams/sessions/{session}', [ExamsController::class, 'updateSession'])->name('exams.sessions.update');
Route::post('/exams/sessions/{session}/papers', [ExamsController::class, 'storePaper'])->name('exams.papers.store');
Route::put('/exams/papers/{paper}', [ExamsController::class, 'updatePaper'])->name('exams.papers.update');
Route::post('/exams/papers/{paper}/candidates', [ExamsController::class, 'addCandidates'])->name('exams.candidates.store');
Route::put('/exams/entries/{entry}', [ExamsController::class, 'updateEntry'])->name('exams.entries.update');
Route::delete('/exams/entries/{entry}', [ExamsController::class, 'destroyEntry'])->name('exams.entries.destroy');
Route::post('/exams/papers/{paper}/seats', [ExamsController::class, 'seat'])->name('exams.seats');
Route::get('/exams/papers/{paper}/seating', [ExamsController::class, 'seating'])->name('exams.seating');
Route::post('/exams/papers/{paper}/invigilators', [ExamsController::class, 'storeInvigilator'])->name('exams.invigilators.store');
Route::delete('/exams/invigilators/{row}', [ExamsController::class, 'destroyInvigilator'])->name('exams.invigilators.destroy');
Route::post('/exams/sessions/{session}/results', [ExamsController::class, 'importResults'])->name('exams.results.import');
Route::post('/exams/sessions/{session}/results/approve', [ExamsController::class, 'approveResults'])->name('exams.results.approve');
