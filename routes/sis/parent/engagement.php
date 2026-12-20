<?php

use App\Http\Controllers\Sis\ParentEngagementController;
use Illuminate\Support\Facades\Route;

// Parent side of engagement (SIS-33). Served as /parent/sis/journal/{entry}/photo, named parent.sis.journal.photo.
Route::get('/journal/{entry}/photo', [ParentEngagementController::class, 'journalPhoto'])->name('journal.photo');
