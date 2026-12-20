<?php

use App\Http\Controllers\Sis\SectionController;
use Illuminate\Support\Facades\Route;

// Sections and their rosters. Served as /sis/sections, named sis.sections.*.
Route::get('/sections', [SectionController::class, 'index'])->name('sections.index');
Route::get('/sections/{section}', [SectionController::class, 'show'])->name('sections.show');
Route::post('/sections/{section}/homeroom', [SectionController::class, 'assignHomeroom'])->name('sections.assign');
