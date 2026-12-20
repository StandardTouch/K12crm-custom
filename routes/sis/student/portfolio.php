<?php

use App\Http\Controllers\Sis\PortfolioController;
use App\Http\Middleware\EnsureSisEnabled;
use Illuminate\Support\Facades\Route;

// Student portfolio (SIS-34): the student adds an item from the portal. Named student.portfolio.store.
Route::middleware([EnsureSisEnabled::class, 'auth:student'])->group(function () {
    Route::post('/portfolio', [PortfolioController::class, 'store'])->name('portfolio.store');
});
