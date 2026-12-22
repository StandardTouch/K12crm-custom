<?php

use App\Http\Controllers\Sis\WellbeingController;
use Illuminate\Support\Facades\Route;

// Wellbeing (SIS-26 to 29). Served as /sis/wellbeing, named sis.wellbeing.*. Student id comes in the body (student_id).
Route::get('/wellbeing', [WellbeingController::class, 'index'])->name('wellbeing.index');
Route::post('/wellbeing/behaviour', [WellbeingController::class, 'storeBehaviour'])->name('wellbeing.behaviour.store');
Route::post('/wellbeing/behaviour/{record}/void', [WellbeingController::class, 'voidBehaviour'])->name('wellbeing.behaviour.void');
Route::post('/wellbeing/support', [WellbeingController::class, 'saveSupport'])->name('wellbeing.support.save');
Route::post('/wellbeing/support/access', [WellbeingController::class, 'grantSupport'])->name('wellbeing.support.grant');
Route::post('/wellbeing/support/access/revoke', [WellbeingController::class, 'revokeSupport'])->name('wellbeing.support.revoke');
Route::post('/wellbeing/safeguarding/cases', [WellbeingController::class, 'openCase'])->name('wellbeing.safeguarding.open');
Route::post('/wellbeing/safeguarding/cases/{case}/entries', [WellbeingController::class, 'caseEntry'])->name('wellbeing.safeguarding.entry');
Route::post('/wellbeing/safeguarding/cases/{case}/status', [WellbeingController::class, 'caseStatus'])->name('wellbeing.safeguarding.status');
Route::post('/wellbeing/safeguarding/cases/{case}/export', [WellbeingController::class, 'caseExport'])->name('wellbeing.safeguarding.export');
Route::post('/wellbeing/clinic/visits', [WellbeingController::class, 'clinicVisit'])->name('wellbeing.clinic.visit');
Route::post('/wellbeing/clinic/medication', [WellbeingController::class, 'clinicMedication'])->name('wellbeing.clinic.medication');
Route::post('/wellbeing/clinic/immunizations', [WellbeingController::class, 'clinicImmunization'])->name('wellbeing.clinic.immunization');
