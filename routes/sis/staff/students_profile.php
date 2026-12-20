<?php

use App\Http\Controllers\Sis\StudentPortalController;
use App\Http\Controllers\Sis\StudentProfileController;
use Illuminate\Support\Facades\Route;

// Student master record: edit identity, photo and approved documents. Served as /sis/students/{student}/...,
// named sis.students.*. Read the student id with $request->route('student') (the /s/{school} mount adds a prefix).
Route::get('/students/{student}/edit', [StudentProfileController::class, 'edit'])->name('students.edit');
Route::post('/students/{student}/profile', [StudentProfileController::class, 'update'])->name('students.profile.update');
Route::get('/students/{student}/photo', [StudentProfileController::class, 'photo'])->name('students.photo');
Route::post('/students/{student}/photo', [StudentProfileController::class, 'uploadPhoto'])->name('students.photo.upload');
Route::post('/students/{student}/documents', [StudentProfileController::class, 'storeDocument'])->name('students.documents.store');
Route::post('/students/{student}/portal/enable', [StudentPortalController::class, 'staffEnable'])->name('students.portal.enable');
Route::post('/students/{student}/portal/reset', [StudentPortalController::class, 'staffReset'])->name('students.portal.reset');
Route::post('/students/{student}/portal/disable', [StudentPortalController::class, 'staffDisable'])->name('students.portal.disable');
