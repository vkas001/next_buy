<?php

declare(strict_types=1);

use Ibiz\Modules\Performance\Http\Controllers\PerfFeedbackController;
use Ibiz\Modules\Performance\Http\Controllers\PerfGoalController;
use Ibiz\Modules\Performance\Http\Controllers\PerfIncrementMappingController;
use Ibiz\Modules\Performance\Http\Controllers\PerfReviewController;
use Ibiz\Modules\Performance\Http\Controllers\PerfReviewCycleController;
use Illuminate\Support\Facades\Route;

/*
| Performance Management (PMS) module — company-realm routes (plan §16 H10).
|
| Registered by PerformanceServiceProvider::registerRoutes() under
| throttle:tenant-api, initialize.tenancy.by.header, auth:api,
| ensure.token.tenant.matches, resolve.tenant.scope, RequireCompanyContext and
| module.enabled:performance, with prefix api/company/performance. Permissions
| follow the performance:<resource>:<action> namespace.
*/

// --- Goals / OKR / KPI -------------------------------------------------------
Route::get('goals', [PerfGoalController::class, 'index'])->name('performance.goals.index')->middleware('permission:performance:goal:view');
Route::post('goals', [PerfGoalController::class, 'store'])->name('performance.goals.store')->middleware('permission:performance:goal:create');
Route::get('goals/{id}', [PerfGoalController::class, 'show'])->whereNumber('id')->name('performance.goals.show')->middleware('permission:performance:goal:view');
Route::put('goals/{id}', [PerfGoalController::class, 'update'])->whereNumber('id')->name('performance.goals.update')->middleware('permission:performance:goal:edit');
Route::delete('goals/{id}', [PerfGoalController::class, 'destroy'])->whereNumber('id')->name('performance.goals.destroy')->middleware('permission:performance:goal:delete');

// --- Review cycles (+ participants) -----------------------------------------
Route::get('review-cycles', [PerfReviewCycleController::class, 'index'])->name('performance.review-cycles.index')->middleware('permission:performance:cycle:view');
Route::post('review-cycles', [PerfReviewCycleController::class, 'store'])->name('performance.review-cycles.store')->middleware('permission:performance:cycle:create');
Route::get('review-cycles/{id}', [PerfReviewCycleController::class, 'show'])->whereNumber('id')->name('performance.review-cycles.show')->middleware('permission:performance:cycle:view');
Route::put('review-cycles/{id}', [PerfReviewCycleController::class, 'update'])->whereNumber('id')->name('performance.review-cycles.update')->middleware('permission:performance:cycle:edit');
Route::delete('review-cycles/{id}', [PerfReviewCycleController::class, 'destroy'])->whereNumber('id')->name('performance.review-cycles.destroy')->middleware('permission:performance:cycle:delete');
Route::post('review-cycles/{id}/close', [PerfReviewCycleController::class, 'close'])->whereNumber('id')->name('performance.review-cycles.close')->middleware('permission:performance:cycle:edit');
Route::get('review-cycles/{id}/participants', [PerfReviewCycleController::class, 'participants'])->whereNumber('id')->name('performance.review-cycles.participants.index')->middleware('permission:performance:cycle:view');
Route::post('review-cycles/{id}/participants', [PerfReviewCycleController::class, 'storeParticipant'])->whereNumber('id')->name('performance.review-cycles.participants.store')->middleware('permission:performance:cycle:edit');

// --- Reviews (self / manager / peer) ----------------------------------------
Route::get('reviews', [PerfReviewController::class, 'index'])->name('performance.reviews.index')->middleware('permission:performance:review:view');
Route::post('reviews', [PerfReviewController::class, 'store'])->name('performance.reviews.store')->middleware('permission:performance:review:create');
Route::get('reviews/{id}', [PerfReviewController::class, 'show'])->whereNumber('id')->name('performance.reviews.show')->middleware('permission:performance:review:view');
Route::put('reviews/{id}', [PerfReviewController::class, 'update'])->whereNumber('id')->name('performance.reviews.update')->middleware('permission:performance:review:edit');
Route::delete('reviews/{id}', [PerfReviewController::class, 'destroy'])->whereNumber('id')->name('performance.reviews.destroy')->middleware('permission:performance:review:delete');
Route::post('reviews/{id}/submit', [PerfReviewController::class, 'submit'])->whereNumber('id')->name('performance.reviews.submit')->middleware('permission:performance:review:submit');
Route::post('reviews/{id}/recommend-increment', [PerfReviewController::class, 'recommendIncrement'])->whereNumber('id')->name('performance.reviews.recommend-increment')->middleware('permission:performance:review:edit');

// --- Feedback / 1-on-1 / PIP -------------------------------------------------
Route::get('feedback', [PerfFeedbackController::class, 'index'])->name('performance.feedback.index')->middleware('permission:performance:feedback:view');
Route::post('feedback', [PerfFeedbackController::class, 'store'])->name('performance.feedback.store')->middleware('permission:performance:feedback:create');
Route::get('feedback/{id}', [PerfFeedbackController::class, 'show'])->whereNumber('id')->name('performance.feedback.show')->middleware('permission:performance:feedback:view');
Route::put('feedback/{id}', [PerfFeedbackController::class, 'update'])->whereNumber('id')->name('performance.feedback.update')->middleware('permission:performance:feedback:edit');
Route::delete('feedback/{id}', [PerfFeedbackController::class, 'destroy'])->whereNumber('id')->name('performance.feedback.destroy')->middleware('permission:performance:feedback:delete');
Route::post('feedback/{id}/close-pip', [PerfFeedbackController::class, 'closePip'])->whereNumber('id')->name('performance.feedback.close-pip')->middleware('permission:performance:feedback:edit');

// --- Appraisal -> increment matrix ------------------------------------------
Route::post('increment-mappings/resolve', [PerfIncrementMappingController::class, 'resolve'])->name('performance.increment-mappings.resolve')->middleware('permission:performance:increment:view');
Route::get('increment-mappings', [PerfIncrementMappingController::class, 'index'])->name('performance.increment-mappings.index')->middleware('permission:performance:increment:view');
Route::post('increment-mappings', [PerfIncrementMappingController::class, 'store'])->name('performance.increment-mappings.store')->middleware('permission:performance:increment:manage');
Route::get('increment-mappings/{id}', [PerfIncrementMappingController::class, 'show'])->whereNumber('id')->name('performance.increment-mappings.show')->middleware('permission:performance:increment:view');
Route::put('increment-mappings/{id}', [PerfIncrementMappingController::class, 'update'])->whereNumber('id')->name('performance.increment-mappings.update')->middleware('permission:performance:increment:manage');
Route::delete('increment-mappings/{id}', [PerfIncrementMappingController::class, 'destroy'])->whereNumber('id')->name('performance.increment-mappings.destroy')->middleware('permission:performance:increment:manage');
