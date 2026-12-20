<?php

use App\Http\Controllers\Sis\ParentReportsController;
use Illuminate\Support\Facades\Route;

// Parent downloads of published report cards and school documents. Signed links only (see ParentReportsController).
// Served under /parent/sis/reports, named parent.sis.reports.*.
Route::get('/reports/cards/{card}/download', [ParentReportsController::class, 'card'])->middleware('signed')->name('reports.card');
Route::get('/reports/documents/{document}/download', [ParentReportsController::class, 'document'])->middleware('signed')->name('reports.document');
