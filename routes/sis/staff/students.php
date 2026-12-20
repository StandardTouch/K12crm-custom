<?php

use App\Http\Controllers\Sis\StudentController;
use Illuminate\Support\Facades\Route;

// Students. Served as /sis/students (and /s/{school}/sis/students), named sis.students.*.
// The read route for a student uses the route parameter name, so both mounts work.
Route::get('/students', [StudentController::class, 'index'])->name('students.index');
Route::get('/students/new', [StudentController::class, 'create'])->name('students.create');
Route::post('/students', [StudentController::class, 'store'])->name('students.store');
Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
Route::post('/students/{student}/place', [StudentController::class, 'place'])->name('students.place');
