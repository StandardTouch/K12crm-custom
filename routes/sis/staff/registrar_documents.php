<?php

use App\Http\Controllers\Sis\DocumentsController;
use Illuminate\Support\Facades\Route;

// Registrar queue for document requests (SIS-39). Served as /sis/documents, named sis.documents.*.
Route::get('/documents', [DocumentsController::class, 'index'])->name('documents.index');
Route::post('/documents/{document}/decide', [DocumentsController::class, 'decide'])->name('documents.decide');
Route::post('/documents/{document}/issue', [DocumentsController::class, 'issue'])->name('documents.issue');
Route::get('/documents/{document}/file', [DocumentsController::class, 'file'])->name('documents.file');
