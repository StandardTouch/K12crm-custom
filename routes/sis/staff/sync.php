<?php

use App\Http\Controllers\Sis\SyncController;
use Illuminate\Support\Facades\Route;

// Integration page (SIS-21): /sis/sync, named sis.sync.*.
Route::get('/sync', [SyncController::class, 'index'])->name('sync.index');
Route::post('/sync/retry', [SyncController::class, 'retryMany'])->name('sync.retry_many');
Route::post('/sync/{event}/retry', [SyncController::class, 'retry'])->name('sync.retry');
Route::post('/sync/keys', [SyncController::class, 'issueKey'])->name('sync.keys.store');
Route::post('/sync/keys/{key}/revoke', [SyncController::class, 'revokeKey'])->name('sync.keys.revoke');
Route::post('/sync/retention', [SyncController::class, 'retention'])->name('sync.retention');
Route::get('/sync/oneroster', [SyncController::class, 'oneRoster'])->name('sync.oneroster');
