<?php

use App\Http\Controllers\Sis\LeadershipController;
use Illuminate\Support\Facades\Route;

// Leadership comparisons, inspection evidence and saved views (SIS-31, 32, 42). Served as /sis/leadership, named sis.leadership.*.
Route::get('/leadership', [LeadershipController::class, 'index'])->name('leadership.index');
Route::post('/leadership/snapshot', [LeadershipController::class, 'snapshot'])->name('leadership.snapshot');
Route::post('/leadership/evidence', [LeadershipController::class, 'storeEvidence'])->name('leadership.evidence.store');
Route::patch('/leadership/evidence/{item}', [LeadershipController::class, 'updateEvidence'])->name('leadership.evidence.update');
Route::post('/leadership/views', [LeadershipController::class, 'storeView'])->name('leadership.views.store');
Route::delete('/leadership/views/{view}', [LeadershipController::class, 'destroyView'])->name('leadership.views.destroy');
