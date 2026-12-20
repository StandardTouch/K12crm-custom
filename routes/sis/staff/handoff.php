<?php

use App\Http\Controllers\Sis\HandoffController;
use Illuminate\Support\Facades\Route;

// Admissions handoff queue and reconciliation. Served as /sis/handoff (and /s/{school}/sis/handoff), named sis.handoff.*.
Route::get('/handoff', [HandoffController::class, 'index'])->name('handoff.index');
Route::post('/handoff/queue', [HandoffController::class, 'queueExisting'])->name('handoff.queue');
Route::post('/handoff/bulk-approve', [HandoffController::class, 'bulkApprove'])->name('handoff.bulk');
Route::get('/handoff/review/{item}', [HandoffController::class, 'review'])->name('handoff.review');
Route::post('/handoff/review/{item}/link', [HandoffController::class, 'link'])->name('handoff.review.link');
Route::post('/handoff/review/{item}/create', [HandoffController::class, 'createNew'])->name('handoff.review.create');
Route::post('/handoff/review/{item}/hold', [HandoffController::class, 'hold'])->name('handoff.review.hold');
Route::post('/handoff/{handoff}/approve', [HandoffController::class, 'approve'])->name('handoff.approve');
Route::post('/handoff/{handoff}/retry', [HandoffController::class, 'retry'])->name('handoff.retry');
