<?php

use App\Http\Controllers\Sis\ParentProgressionController;
use Illuminate\Support\Facades\Route;

// Parent pages for grades and subject choice (lane C). Served as /parent/sis/progression/choices, named
// parent.sis.progression.*. Results are shown by the GradesSection slot on the child page.
Route::post('/progression/choices', [ParentProgressionController::class, 'choose'])->name('progression.choices.store');
