<?php

use App\Http\Controllers\Sis\ParentRequestController;
use Illuminate\Support\Facades\Route;

// Parent document requests (SIS-39). Served as /parent/sis/requests/{student}, named parent.sis.requests.store.
Route::post('/requests/{student}', [ParentRequestController::class, 'store'])->name('requests.store');
Route::get('/requests/files/{letterRequest}', [ParentRequestController::class, 'file'])->middleware('signed')->name('requests.file');
