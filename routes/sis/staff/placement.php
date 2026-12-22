<?php

use App\Http\Controllers\Sis\PlacementController;
use Illuminate\Support\Facades\Route;

// Bulk section placement. Served as /sis/placement (and /s/{school}/sis/placement), named sis.placement.*.
Route::get('/placement', [PlacementController::class, 'index'])->name('placement.index');
Route::post('/placement', [PlacementController::class, 'store'])->name('placement.store');
