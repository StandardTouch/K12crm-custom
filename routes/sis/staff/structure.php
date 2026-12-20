<?php

use App\Http\Controllers\Sis\StructureController;
use Illuminate\Support\Facades\Route;

// SIS > Setup > Structure (lane A). Served as /sis/setup/structure, named sis.setup.structure*.
Route::get('/setup/structure', [StructureController::class, 'index'])->name('setup.structure');
Route::post('/setup/structure/subjects', [StructureController::class, 'storeSubject'])->name('setup.structure.subjects.store');
Route::put('/setup/structure/subjects/{subject}', [StructureController::class, 'updateSubject'])->name('setup.structure.subjects.update');
Route::post('/setup/structure/courses', [StructureController::class, 'storeCourse'])->name('setup.structure.courses.store');
Route::put('/setup/structure/courses/{course}', [StructureController::class, 'updateCourse'])->name('setup.structure.courses.update');
Route::post('/setup/structure/rooms', [StructureController::class, 'storeRoom'])->name('setup.structure.rooms.store');
Route::put('/setup/structure/rooms/{room}', [StructureController::class, 'updateRoom'])->name('setup.structure.rooms.update');
Route::post('/setup/structure/class-groups', [StructureController::class, 'storeClassGroup'])->name('setup.structure.class_groups.store');
Route::put('/setup/structure/class-groups/{group}', [StructureController::class, 'updateClassGroup'])->name('setup.structure.class_groups.update');
Route::post('/setup/structure/class-groups/{group}/members', [StructureController::class, 'addMembers'])->name('setup.structure.class_groups.members');
Route::post('/setup/structure/class-groups/{group}/members/from-section', [StructureController::class, 'addFromSection'])->name('setup.structure.class_groups.members.section');
Route::post('/setup/structure/members/{member}/end', [StructureController::class, 'endMember'])->name('setup.structure.members.end');
Route::post('/setup/structure/class-groups/{group}/assignments', [StructureController::class, 'assign'])->name('setup.structure.assignments.store');
Route::post('/setup/structure/assignments/{assignment}/end', [StructureController::class, 'endAssignment'])->name('setup.structure.assignments.end');
Route::put('/setup/structure/staff/{user}/campuses', [StructureController::class, 'staffCampuses'])->name('setup.structure.staff.campuses');
