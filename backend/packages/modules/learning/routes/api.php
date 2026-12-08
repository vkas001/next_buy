<?php

declare(strict_types=1);

use Ibiz\Modules\Learning\Http\Controllers\AssessmentController;
use Ibiz\Modules\Learning\Http\Controllers\CertificationController;
use Ibiz\Modules\Learning\Http\Controllers\CourseController;
use Ibiz\Modules\Learning\Http\Controllers\CourseModuleController;
use Ibiz\Modules\Learning\Http\Controllers\EnrollmentController;
use Ibiz\Modules\Learning\Http\Controllers\LessonController;
use Ibiz\Modules\Learning\Http\Controllers\SkillMatrixController;
use Illuminate\Support\Facades\Route;

/*
| Learning & Development (LMS) module — company-realm routes (plan §16 H11).
|
| Registered by LearningServiceProvider::registerRoutes() under throttle:tenant-api,
| initialize.tenancy.by.header, auth:api, ensure.token.tenant.matches,
| resolve.tenant.scope, RequireCompanyContext and module.enabled:learning, with
| prefix api/company/learning. Permissions follow learning:<resource>:<action>.
*/

// --- Courses (catalogue) -----------------------------------------------------
Route::get('courses', [CourseController::class, 'index'])->name('learning.courses.index')->middleware('permission:learning:course:view');
Route::post('courses', [CourseController::class, 'store'])->name('learning.courses.store')->middleware('permission:learning:course:create');
Route::get('courses/{id}', [CourseController::class, 'show'])->name('learning.courses.show')->middleware('permission:learning:course:view');
Route::put('courses/{id}', [CourseController::class, 'update'])->name('learning.courses.update')->middleware('permission:learning:course:edit');
Route::delete('courses/{id}', [CourseController::class, 'destroy'])->name('learning.courses.destroy')->middleware('permission:learning:course:delete');

// --- Course modules (curriculum) --------------------------------------------
Route::get('course-modules', [CourseModuleController::class, 'index'])->name('learning.course-modules.index')->middleware('permission:learning:module:view');
Route::post('course-modules', [CourseModuleController::class, 'store'])->name('learning.course-modules.store')->middleware('permission:learning:module:create');
Route::get('course-modules/{id}', [CourseModuleController::class, 'show'])->name('learning.course-modules.show')->middleware('permission:learning:module:view');
Route::put('course-modules/{id}', [CourseModuleController::class, 'update'])->name('learning.course-modules.update')->middleware('permission:learning:module:edit');
Route::delete('course-modules/{id}', [CourseModuleController::class, 'destroy'])->name('learning.course-modules.destroy')->middleware('permission:learning:module:delete');

// --- Lessons -----------------------------------------------------------------
Route::get('lessons', [LessonController::class, 'index'])->name('learning.lessons.index')->middleware('permission:learning:lesson:view');
Route::post('lessons', [LessonController::class, 'store'])->name('learning.lessons.store')->middleware('permission:learning:lesson:create');
Route::get('lessons/{id}', [LessonController::class, 'show'])->name('learning.lessons.show')->middleware('permission:learning:lesson:view');
Route::put('lessons/{id}', [LessonController::class, 'update'])->name('learning.lessons.update')->middleware('permission:learning:lesson:edit');
Route::delete('lessons/{id}', [LessonController::class, 'destroy'])->name('learning.lessons.destroy')->middleware('permission:learning:lesson:delete');

// --- Enrollments (progress / completion) ------------------------------------
Route::get('enrollments', [EnrollmentController::class, 'index'])->name('learning.enrollments.index')->middleware('permission:learning:enrollment:view');
Route::post('enrollments', [EnrollmentController::class, 'store'])->name('learning.enrollments.store')->middleware('permission:learning:enrollment:create');
Route::get('enrollments/{id}', [EnrollmentController::class, 'show'])->name('learning.enrollments.show')->middleware('permission:learning:enrollment:view');
Route::put('enrollments/{id}', [EnrollmentController::class, 'update'])->name('learning.enrollments.update')->middleware('permission:learning:enrollment:edit');
Route::delete('enrollments/{id}', [EnrollmentController::class, 'destroy'])->name('learning.enrollments.destroy')->middleware('permission:learning:enrollment:delete');
Route::post('enrollments/{id}/progress', [EnrollmentController::class, 'progress'])->name('learning.enrollments.progress')->middleware('permission:learning:enrollment:progress');

// --- Skill matrix (employee x skill x level) --------------------------------
Route::get('skill-matrix', [SkillMatrixController::class, 'index'])->name('learning.skill-matrix.index')->middleware('permission:learning:skill:view');
Route::post('skill-matrix', [SkillMatrixController::class, 'store'])->name('learning.skill-matrix.store')->middleware('permission:learning:skill:create');
Route::get('skill-matrix/{id}', [SkillMatrixController::class, 'show'])->name('learning.skill-matrix.show')->middleware('permission:learning:skill:view');
Route::put('skill-matrix/{id}', [SkillMatrixController::class, 'update'])->name('learning.skill-matrix.update')->middleware('permission:learning:skill:edit');
Route::delete('skill-matrix/{id}', [SkillMatrixController::class, 'destroy'])->name('learning.skill-matrix.destroy')->middleware('permission:learning:skill:delete');

// --- Certifications (+ renewal) ---------------------------------------------
Route::get('certifications', [CertificationController::class, 'index'])->name('learning.certifications.index')->middleware('permission:learning:certification:view');
Route::post('certifications', [CertificationController::class, 'store'])->name('learning.certifications.store')->middleware('permission:learning:certification:create');
Route::get('certifications/{id}', [CertificationController::class, 'show'])->name('learning.certifications.show')->middleware('permission:learning:certification:view');
Route::put('certifications/{id}', [CertificationController::class, 'update'])->name('learning.certifications.update')->middleware('permission:learning:certification:edit');
Route::delete('certifications/{id}', [CertificationController::class, 'destroy'])->name('learning.certifications.destroy')->middleware('permission:learning:certification:delete');
Route::post('certifications/{id}/renew', [CertificationController::class, 'renew'])->name('learning.certifications.renew')->middleware('permission:learning:certification:renew');

// --- Assessments (quiz + score, auto-certificate on pass) -------------------
Route::get('assessments', [AssessmentController::class, 'index'])->name('learning.assessments.index')->middleware('permission:learning:assessment:view');
Route::post('assessments', [AssessmentController::class, 'store'])->name('learning.assessments.store')->middleware('permission:learning:assessment:create');
Route::get('assessments/{id}', [AssessmentController::class, 'show'])->name('learning.assessments.show')->middleware('permission:learning:assessment:view');
Route::put('assessments/{id}', [AssessmentController::class, 'update'])->name('learning.assessments.update')->middleware('permission:learning:assessment:edit');
Route::delete('assessments/{id}', [AssessmentController::class, 'destroy'])->name('learning.assessments.destroy')->middleware('permission:learning:assessment:delete');
Route::post('assessments/{id}/result', [AssessmentController::class, 'result'])->name('learning.assessments.result')->middleware('permission:learning:assessment:result');
