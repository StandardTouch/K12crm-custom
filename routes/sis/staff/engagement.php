<?php

use App\Http\Controllers\Sis\EngagementController;
use Illuminate\Support\Facades\Route;

// Engagement (SIS-33 to SIS-38). Served as /sis/engagement, named sis.engagement.*.
Route::get('/engagement', [EngagementController::class, 'index'])->name('engagement.index');
Route::post('/engagement/journal', [EngagementController::class, 'storeJournal'])->name('engagement.journal.store');
Route::post('/engagement/journal/{entry}/approve', [EngagementController::class, 'approveJournal'])->name('engagement.journal.approve');
Route::get('/engagement/journal/{entry}/photo', [EngagementController::class, 'journalPhoto'])->name('engagement.journal.photo');
Route::post('/engagement/portfolio/{item}/approve', [EngagementController::class, 'approvePortfolio'])->name('engagement.portfolio.approve');
Route::post('/engagement/houses', [EngagementController::class, 'storeHouse'])->name('engagement.houses.store');
Route::post('/engagement/houses/assign', [EngagementController::class, 'assignHouse'])->name('engagement.houses.assign');
Route::post('/engagement/houses/{house}/points', [EngagementController::class, 'awardPoints'])->name('engagement.houses.points');
Route::post('/engagement/competitions', [EngagementController::class, 'storeCompetition'])->name('engagement.competitions.store');
Route::post('/engagement/achievements', [EngagementController::class, 'storeAchievement'])->name('engagement.achievements.store');
Route::post('/engagement/ids', [EngagementController::class, 'issueId'])->name('engagement.ids.issue');
Route::post('/engagement/ids/{digitalId}/revoke', [EngagementController::class, 'revokeId'])->name('engagement.ids.revoke');
Route::get('/engagement/ids/{digitalId}/card', [EngagementController::class, 'card'])->name('engagement.ids.card');
