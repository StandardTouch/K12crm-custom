<?php

use App\Http\Controllers\Sis\LifecycleController;
use App\Http\Controllers\Sis\RolloverController;
use Illuminate\Support\Facades\Route;

// Year-end rollover (screen 9) and student lifecycle steps. Served as /sis/rollover and /sis/lifecycle/{student}.
// Route params are read with $request->route(...) so both the plain and the /s/{school} mounts work.
Route::get('/rollover', [RolloverController::class, 'index'])->name('rollover.index');
Route::post('/rollover', [RolloverController::class, 'store'])->name('rollover.store');
Route::patch('/rollover/{run}/items', [RolloverController::class, 'updateItems'])->name('rollover.items');
Route::post('/rollover/{run}/apply', [RolloverController::class, 'apply'])->name('rollover.apply');
Route::post('/rollover/{run}/retry', [RolloverController::class, 'retry'])->name('rollover.retry');
Route::post('/rollover/{run}/stop', [RolloverController::class, 'stop'])->name('rollover.stop');
Route::post('/rollover/{run}/cancel', [RolloverController::class, 'cancel'])->name('rollover.cancel');
Route::get('/rollover/{run}/status', [RolloverController::class, 'status'])->name('rollover.status');
Route::get('/rollover/{run}/results.csv', [RolloverController::class, 'results'])->name('rollover.results');

Route::post('/lifecycle/{student}', [LifecycleController::class, 'store'])->name('lifecycle.store');
