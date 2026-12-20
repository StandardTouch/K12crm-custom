<?php

use App\Http\Controllers\Sis\BookingsController;
use Illuminate\Support\Facades\Route;

// SIS > Bookings (lane A). Served as /sis/bookings, named sis.bookings.*.
Route::get('/bookings', [BookingsController::class, 'index'])->name('bookings.index');
Route::post('/bookings/resources', [BookingsController::class, 'storeResource'])->name('bookings.resources.store');
Route::put('/bookings/resources/{resource}', [BookingsController::class, 'updateResource'])->name('bookings.resources.update');
Route::post('/bookings', [BookingsController::class, 'store'])->name('bookings.store');
Route::delete('/bookings/{booking}', [BookingsController::class, 'destroy'])->name('bookings.destroy');
