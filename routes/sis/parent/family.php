<?php

use App\Http\Controllers\Sis\FamilyParentController;
use Illuminate\Support\Facades\Route;

// Parent: conferences, consents, document uploads and letters. Served under /parent/sis, named parent.sis.family.*.
Route::post('/conference-slots/{slot}/book/{student}', [FamilyParentController::class, 'book'])->name('family.book');
Route::post('/conference-slots/{slot}/cancel/{student}', [FamilyParentController::class, 'cancel'])->name('family.cancel');
Route::post('/consents/{response}/answer', [FamilyParentController::class, 'answer'])->name('family.answer');
Route::post('/document-requests/{document}/upload', [FamilyParentController::class, 'upload'])->name('family.upload');
Route::get('/letters/{letter}/pdf', [FamilyParentController::class, 'letter'])->name('family.letter');
