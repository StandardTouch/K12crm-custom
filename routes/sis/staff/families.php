<?php

use App\Http\Controllers\Sis\FamilyController;
use Illuminate\Support\Facades\Route;

// Families and guardians (SIS-03). Served as /sis/families/... and /sis/students/{student}/..., named sis.families.* / sis.guardians.*.
Route::get('/families/duplicates', [FamilyController::class, 'duplicates'])->name('families.duplicates');
Route::post('/families/duplicates/same', [FamilyController::class, 'same'])->name('families.duplicates.same');
Route::post('/families/duplicates/different', [FamilyController::class, 'different'])->name('families.duplicates.different');
Route::post('/students/{student}/guardians', [FamilyController::class, 'addGuardian'])->name('families.guardians.store');
Route::post('/students/{student}/guardians/{guardian}/rights', [FamilyController::class, 'rights'])->name('families.guardians.rights');
Route::post('/students/{student}/family/channel', [FamilyController::class, 'channel'])->name('families.channel');
