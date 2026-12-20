<?php

use App\Http\Controllers\Sis\TimetableController;
use Illuminate\Support\Facades\Route;

// SIS > Timetable (lane A). Served as /sis/timetable, named sis.timetable.*.
Route::get('/timetable', [TimetableController::class, 'index'])->name('timetable.index');
Route::get('/timetable/tools', [TimetableController::class, 'tools'])->name('timetable.tools');
Route::post('/timetable/versions', [TimetableController::class, 'storeVersion'])->name('timetable.versions.store');
Route::post('/timetable/versions/{version}/copy', [TimetableController::class, 'copyVersion'])->name('timetable.versions.copy');
Route::post('/timetable/versions/{version}/approve', [TimetableController::class, 'approve'])->name('timetable.versions.approve');
Route::post('/timetable/versions/{version}/publish', [TimetableController::class, 'publish'])->name('timetable.versions.publish');
Route::post('/timetable/versions/{version}/archive', [TimetableController::class, 'archive'])->name('timetable.versions.archive');
Route::post('/timetable/versions/{version}/cells', [TimetableController::class, 'storeCell'])->name('timetable.cells.store');
Route::put('/timetable/cells/{slot}', [TimetableController::class, 'updateCell'])->name('timetable.cells.update');
Route::delete('/timetable/cells/{slot}', [TimetableController::class, 'destroyCell'])->name('timetable.cells.destroy');
Route::post('/timetable/import/preview', [TimetableController::class, 'importPreview'])->name('timetable.import.preview');
Route::post('/timetable/import', [TimetableController::class, 'importStore'])->name('timetable.import.store');
Route::post('/timetable/cover', [TimetableController::class, 'cover'])->name('timetable.cover');
