<?php

use App\Http\Controllers\Sis\FamilyWorkflowController;
use Illuminate\Support\Facades\Route;

// Family workflows, served as /sis/family-workflows, named sis.family_workflows.*.
Route::get('/family-workflows', [FamilyWorkflowController::class, 'index'])->name('family_workflows.index');
Route::post('/family-workflows/conferences', [FamilyWorkflowController::class, 'publishConference'])->name('family_workflows.conferences');
Route::put('/family-workflows/conferences/{event}', [FamilyWorkflowController::class, 'updateConference'])->name('family_workflows.conferences.update');
Route::post('/family-workflows/conferences/{event}/cancel', [FamilyWorkflowController::class, 'cancelConference'])->name('family_workflows.conferences.cancel');
Route::delete('/family-workflows/conference-slots/{slot}', [FamilyWorkflowController::class, 'destroySlot'])->name('family_workflows.slots.destroy');
Route::post('/family-workflows/consents', [FamilyWorkflowController::class, 'storeConsent'])->name('family_workflows.consents');
Route::post('/family-workflows/consents/{form}/chase', [FamilyWorkflowController::class, 'chaseConsent'])->name('family_workflows.consents.chase');
Route::post('/family-workflows/letters', [FamilyWorkflowController::class, 'storeLetter'])->name('family_workflows.letters');
Route::get('/family-workflows/letters/{letter}/pdf', [FamilyWorkflowController::class, 'letterPdf'])->name('family_workflows.letters.pdf');
Route::post('/family-workflows/documents', [FamilyWorkflowController::class, 'requestDocument'])->name('family_workflows.documents');
Route::get('/family-workflows/documents/{document}/file', [FamilyWorkflowController::class, 'documentFile'])->name('family_workflows.documents.file');
Route::post('/family-workflows/documents/{document}/review', [FamilyWorkflowController::class, 'reviewDocument'])->name('family_workflows.documents.review');
