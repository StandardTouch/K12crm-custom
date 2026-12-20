<?php

use App\Http\Controllers\Sis\ParentChildController;
use Illuminate\Support\Facades\Route;

// Parent child page (SIS-15). Served as /parent/sis/children/{student}, named parent.sis.children.show.
Route::get('/children/{student}', [ParentChildController::class, 'show'])->name('children.show');
