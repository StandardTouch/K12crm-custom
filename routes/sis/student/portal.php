<?php

use App\Http\Controllers\Sis\StudentPortalController;
use App\Http\Middleware\EnsureSisEnabled;
use Illuminate\Support\Facades\Route;

// Student portal (SIS-15). Mounted at /student with name prefix student: student.login, student.home, and so on.
// The login pages are open; the school is checked on sign-in (school must have SIS on). Home needs a student login.
Route::get('/login', [StudentPortalController::class, 'loginForm'])->name('login');
Route::post('/login', [StudentPortalController::class, 'login'])->middleware('throttle:student-login')->name('login.store');
Route::middleware([EnsureSisEnabled::class, 'auth:student'])->group(function () {
    Route::post('/logout', [StudentPortalController::class, 'logout'])->name('logout');
    Route::get('/', [StudentPortalController::class, 'home'])->name('home');
    Route::get('/password', [StudentPortalController::class, 'passwordForm'])->name('password');
    Route::post('/password', [StudentPortalController::class, 'changePassword'])->name('password.store');
});
