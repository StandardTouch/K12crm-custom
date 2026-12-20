<?php

use App\Http\Controllers\Sis\SafetyController;
use Illuminate\Support\Facades\Route;

// Safety (SIS-16). Served as /sis/safety, named sis.safety.*.
Route::get('/safety', [SafetyController::class, 'index'])->name('safety.index');
Route::post('/safety/alerts', [SafetyController::class, 'storeAlert'])->name('safety.alerts.store');
Route::post('/safety/alerts/{alert}/resolve', [SafetyController::class, 'resolveAlert'])->name('safety.alerts.resolve');
Route::post('/safety/pickup', [SafetyController::class, 'storePickup'])->name('safety.pickup.store');
Route::post('/safety/pickup/{person}/deactivate', [SafetyController::class, 'deactivatePickup'])->name('safety.pickup.deactivate');
Route::post('/safety/contacts', [SafetyController::class, 'storeContact'])->name('safety.contacts.store');
Route::post('/safety/incidents', [SafetyController::class, 'storeIncident'])->name('safety.incidents.store');
