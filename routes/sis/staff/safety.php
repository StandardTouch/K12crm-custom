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
Route::put('/safety/contacts/{contact}', [SafetyController::class, 'updateContact'])->name('safety.contacts.update');
Route::delete('/safety/contacts/{contact}', [SafetyController::class, 'destroyContact'])->name('safety.contacts.destroy');
Route::post('/safety/pickup/release', [SafetyController::class, 'release'])->name('safety.pickup.release');
Route::post('/safety/pickup/{person}/photo', [SafetyController::class, 'storePickupPhoto'])->name('safety.pickup.photo.store');
Route::get('/safety/pickup/{person}/photo', [SafetyController::class, 'pickupPhoto'])->name('safety.pickup.photo');
Route::put('/safety/incidents/{incident}', [SafetyController::class, 'updateIncident'])->name('safety.incidents.update');
Route::post('/safety/incidents/{incident}/close', [SafetyController::class, 'closeIncident'])->name('safety.incidents.close');
Route::post('/safety/incidents/{incident}/acknowledge', [SafetyController::class, 'acknowledge'])->name('safety.incidents.acknowledge');
Route::post('/safety/incidents/{incident}/notify-parent', [SafetyController::class, 'notifyParentRoute'])->name('safety.incidents.notify_parent');
