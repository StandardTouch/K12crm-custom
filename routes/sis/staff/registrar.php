<?php

use App\Http\Controllers\Sis\RegistrarController;
use Illuminate\Support\Facades\Route;

// Registrar reports, exports and authority files (SIS-18). Served as /sis/registrar, named sis.registrar.*.
Route::get('/registrar', [RegistrarController::class, 'index'])->name('registrar.index');
Route::get('/registrar/export', [RegistrarController::class, 'export'])->name('registrar.export');
Route::post('/registrar/authority', [RegistrarController::class, 'generate'])->name('registrar.authority.generate');
Route::get('/registrar/authority/{submission}/file', [RegistrarController::class, 'download'])->name('registrar.authority.file');
Route::patch('/registrar/authority/{submission}', [RegistrarController::class, 'outcome'])->name('registrar.authority.outcome');
Route::post('/registrar/authority/{submission}/reconcile', [RegistrarController::class, 'reconcile'])->name('registrar.authority.reconcile');
