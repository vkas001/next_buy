<?php

declare(strict_types=1);

use Ibiz\Modules\Recruitment\Http\Controllers\ApplicantController;
use Ibiz\Modules\Recruitment\Http\Controllers\InterviewController;
use Ibiz\Modules\Recruitment\Http\Controllers\OfferController;
use Ibiz\Modules\Recruitment\Http\Controllers\PostingController;
use Ibiz\Modules\Recruitment\Http\Controllers\RequisitionController;
use Illuminate\Support\Facades\Route;

/*
| Recruitment / ATS module — company-realm routes (plan §16 H9).
|
| Registered by RecruitmentServiceProvider::registerRoutes() under
| throttle:tenant-api, initialize.tenancy.by.header, auth:api,
| ensure.token.tenant.matches, resolve.tenant.scope, RequireCompanyContext and
| module.enabled:recruitment, with prefix api/company/recruitment. Permissions
| follow the recruitment:<resource>:<action> namespace.
*/

// --- Job requisitions (+ approval) ------------------------------------------
Route::get('requisitions', [RequisitionController::class, 'index'])->name('recruitment.requisitions.index')->middleware('permission:recruitment:requisition:view');
Route::post('requisitions', [RequisitionController::class, 'store'])->name('recruitment.requisitions.store')->middleware('permission:recruitment:requisition:create');
Route::get('requisitions/{id}', [RequisitionController::class, 'show'])->name('recruitment.requisitions.show')->middleware('permission:recruitment:requisition:view');
Route::put('requisitions/{id}', [RequisitionController::class, 'update'])->name('recruitment.requisitions.update')->middleware('permission:recruitment:requisition:edit');
Route::delete('requisitions/{id}', [RequisitionController::class, 'destroy'])->name('recruitment.requisitions.destroy')->middleware('permission:recruitment:requisition:delete');
Route::post('requisitions/{id}/approve', [RequisitionController::class, 'approve'])->name('recruitment.requisitions.approve')->middleware('permission:recruitment:requisition:approve');

// --- Job postings ------------------------------------------------------------
Route::get('postings', [PostingController::class, 'index'])->name('recruitment.postings.index')->middleware('permission:recruitment:posting:view');
Route::post('postings', [PostingController::class, 'store'])->name('recruitment.postings.store')->middleware('permission:recruitment:posting:create');
Route::get('postings/{id}', [PostingController::class, 'show'])->name('recruitment.postings.show')->middleware('permission:recruitment:posting:view');
Route::put('postings/{id}', [PostingController::class, 'update'])->name('recruitment.postings.update')->middleware('permission:recruitment:posting:edit');
Route::delete('postings/{id}', [PostingController::class, 'destroy'])->name('recruitment.postings.destroy')->middleware('permission:recruitment:posting:delete');

// --- Applicants (Kanban pipeline) -------------------------------------------
Route::get('applicants', [ApplicantController::class, 'index'])->name('recruitment.applicants.index')->middleware('permission:recruitment:applicant:view');
Route::post('applicants', [ApplicantController::class, 'store'])->name('recruitment.applicants.store')->middleware('permission:recruitment:applicant:create');
Route::get('applicants/{id}', [ApplicantController::class, 'show'])->name('recruitment.applicants.show')->middleware('permission:recruitment:applicant:view');
Route::put('applicants/{id}', [ApplicantController::class, 'update'])->name('recruitment.applicants.update')->middleware('permission:recruitment:applicant:edit');
Route::delete('applicants/{id}', [ApplicantController::class, 'destroy'])->name('recruitment.applicants.destroy')->middleware('permission:recruitment:applicant:delete');
Route::post('applicants/{id}/hire', [ApplicantController::class, 'hire'])->name('recruitment.applicants.hire')->middleware('permission:recruitment:applicant:hire');
Route::post('applicants/{id}/reject', [ApplicantController::class, 'reject'])->name('recruitment.applicants.reject')->middleware('permission:recruitment:applicant:edit');

// --- Interviews (scorecards) -------------------------------------------------
Route::get('interviews', [InterviewController::class, 'index'])->name('recruitment.interviews.index')->middleware('permission:recruitment:interview:view');
Route::post('interviews', [InterviewController::class, 'store'])->name('recruitment.interviews.store')->middleware('permission:recruitment:interview:create');
Route::get('interviews/{id}', [InterviewController::class, 'show'])->name('recruitment.interviews.show')->middleware('permission:recruitment:interview:view');
Route::put('interviews/{id}', [InterviewController::class, 'update'])->name('recruitment.interviews.update')->middleware('permission:recruitment:interview:edit');
Route::delete('interviews/{id}', [InterviewController::class, 'destroy'])->name('recruitment.interviews.destroy')->middleware('permission:recruitment:interview:delete');

// --- Offers ------------------------------------------------------------------
Route::get('offers', [OfferController::class, 'index'])->name('recruitment.offers.index')->middleware('permission:recruitment:offer:view');
Route::post('offers', [OfferController::class, 'store'])->name('recruitment.offers.store')->middleware('permission:recruitment:offer:create');
Route::get('offers/{id}', [OfferController::class, 'show'])->name('recruitment.offers.show')->middleware('permission:recruitment:offer:view');
Route::put('offers/{id}', [OfferController::class, 'update'])->name('recruitment.offers.update')->middleware('permission:recruitment:offer:edit');
Route::delete('offers/{id}', [OfferController::class, 'destroy'])->name('recruitment.offers.destroy')->middleware('permission:recruitment:offer:delete');
