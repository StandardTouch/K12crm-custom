<?php

use App\Http\Controllers\Sis\ImportController;
use Illuminate\Support\Facades\Route;

// Import wizard (SIS-19). Served as /sis/import and /sis/import/{batch}, named sis.import.*.
Route::get('/import', [ImportController::class, 'index'])->name('import.index');
Route::get('/import/template/{type}', [ImportController::class, 'template'])->name('import.template');
Route::post('/import', [ImportController::class, 'store'])->name('import.store');
Route::get('/import/{batch}', [ImportController::class, 'index'])->name('import.show');
Route::put('/import/{batch}/mapping', [ImportController::class, 'mapping'])->name('import.mapping');
Route::post('/import/{batch}/preview', [ImportController::class, 'preview'])->name('import.preview');
Route::patch('/import/{batch}/rows/{row}', [ImportController::class, 'choose'])->name('import.choose');
Route::post('/import/{batch}/run', [ImportController::class, 'run'])->name('import.run');
Route::post('/import/{batch}/undo', [ImportController::class, 'undo'])->name('import.undo');
Route::get('/import/{batch}/results.csv', [ImportController::class, 'results'])->name('import.results');
