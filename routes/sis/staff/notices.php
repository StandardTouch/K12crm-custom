<?php

use App\Http\Controllers\Sis\NoticeController;
use Illuminate\Support\Facades\Route;

// Notices by audience, served as /sis/notices, named sis.notices.*.
Route::get('/notices', [NoticeController::class, 'index'])->name('notices.index');
Route::post('/notices', [NoticeController::class, 'store'])->name('notices.store');
Route::put('/notices/settings', [NoticeController::class, 'settings'])->name('notices.settings');
Route::get('/notices/{notice}', [NoticeController::class, 'show'])->name('notices.show');
Route::post('/notices/{notice}/approve', [NoticeController::class, 'approve'])->name('notices.approve');
