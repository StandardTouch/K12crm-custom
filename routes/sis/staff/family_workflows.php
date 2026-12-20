<?php

use App\Http\Controllers\Sis\FamilyWorkflowController;
use Illuminate\Support\Facades\Route;

// Family workflows, served as /sis/family-workflows, named sis.family_workflows.*.
Route::get('/family-workflows', [FamilyWorkflowController::class, 'index'])->name('family_workflows.index');
Route::post('/family-workflows/conferences', [FamilyWorkflowController::class, 'publishConference'])->name('family_workflows.conferences');
Route::post('/family-workflows/consents', [FamilyWorkflowController::class, 'storeConsent'])->name('family_workflows.consents');
Route::post('/family-workflows/consents/{form}/chase', [FamilyWorkflowController::class, 'chaseConsent'])->name('family_workflows.consents.chase');
Route::post('/family-workflows/letters', [FamilyWorkflowController::class, 'storeLetter'])->name('family_workflows.letters');
Route::get('/family-workflows/letters/{letter}/pdf', [FamilyWorkflowController::class, 'letterPdf'])->name('family_workflows.letters.pdf');
Route::post('/family-workflows/documents', [FamilyWorkflowController::class, 'requestDocument'])->name('family_workflows.documents');
