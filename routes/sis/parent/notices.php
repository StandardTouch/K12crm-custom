<?php

use App\Http\Controllers\Sis\FamilyNoticeController;
use Illuminate\Support\Facades\Route;

// Parent: mark a school notice as read. Served as /parent/sis/notices/{delivery}/read.
Route::post('/notices/{delivery}/read', [FamilyNoticeController::class, 'read'])->name('notices.read');
