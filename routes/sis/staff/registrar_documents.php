<?php

use App\Http\Controllers\Sis\LetterRequestController;
use Illuminate\Support\Facades\Route;

// Registrar queue for document requests (SIS-39). Served as /sis/documents, named sis.documents.*.
Route::get('/documents', [LetterRequestController::class, 'index'])->name('documents.index');
Route::post('/documents/{document}/decide', [LetterRequestController::class, 'decide'])->name('documents.decide');
Route::post('/documents/{document}/issue', [LetterRequestController::class, 'issue'])->name('documents.issue');
Route::get('/documents/{document}/file', [LetterRequestController::class, 'file'])->name('documents.file');
