<?php

use App\Http\Controllers\Sis\DocumentsController;
use App\Http\Controllers\Sis\ReportsController;
use Illuminate\Support\Facades\Route;

// Report cards, transcripts and school letters (lane C). Served as /sis/reports, named sis.reports.*.
Route::get('/reports', [ReportsController::class, 'index'])->name('reports.index');
Route::post('/reports/templates', [ReportsController::class, 'storeTemplate'])->name('reports.templates.store');
Route::post('/reports/generate', [ReportsController::class, 'generate'])->name('reports.generate');
Route::post('/reports/transition', [ReportsController::class, 'transition'])->name('reports.transition');
Route::get('/reports/cards/{card}', [ReportsController::class, 'card'])->name('reports.card');
Route::patch('/reports/cards/{card}/comments', [ReportsController::class, 'saveComment'])->name('reports.comments');
Route::post('/reports/cards/{card}/comment-draft', [ReportsController::class, 'commentDraft'])->name('reports.comment_draft');
Route::post('/reports/cards/{card}/revision', [ReportsController::class, 'revise'])->name('reports.revision');
Route::get('/reports/cards/{card}/pdf', [ReportsController::class, 'pdf'])->name('reports.pdf');
Route::post('/reports/documents/transcript/{student}', [DocumentsController::class, 'transcript'])->name('reports.documents.transcript');
Route::post('/reports/documents/letter/{student}', [DocumentsController::class, 'letter'])->name('reports.documents.letter');
Route::post('/reports/documents/authority', [DocumentsController::class, 'authority'])->name('reports.documents.authority');
Route::post('/reports/documents/{document}/revoke', [DocumentsController::class, 'revoke'])->name('reports.documents.revoke');
Route::get('/reports/documents/{document}/pdf', [DocumentsController::class, 'download'])->name('reports.documents.pdf');
