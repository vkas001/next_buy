<?php

// Hospital module routes — registered under module.enabled:hospital middleware.
// The module prefix (api/company/hospital) is applied by ModuleServiceProvider.

use Ibiz\Modules\Hospital\Http\Controllers\HospAdmissionController;
use Ibiz\Modules\Hospital\Http\Controllers\HospBedController;
use Ibiz\Modules\Hospital\Http\Controllers\HospDepartmentController;
use Ibiz\Modules\Hospital\Http\Controllers\HospEncounterController;
use Ibiz\Modules\Hospital\Http\Controllers\HospLabOrderController;
use Ibiz\Modules\Hospital\Http\Controllers\HospLabTestController;
use Ibiz\Modules\Hospital\Http\Controllers\HospPatientController;
use Ibiz\Modules\Hospital\Http\Controllers\HospPractitionerController;
use Ibiz\Modules\Hospital\Http\Controllers\HospVisitTypeController;
use Ibiz\Modules\Hospital\Http\Controllers\HospWardController;
use Illuminate\Support\Facades\Route;

// --- Encounters (workflow) ---------------------------------------------------
Route::get('encounters', [HospEncounterController::class, 'index'])
    ->name('hosp-encounters.index')
    ->middleware('permission:hosp_encounter:view');
Route::post('encounters', [HospEncounterController::class, 'store'])
    ->name('hosp-encounters.store')
    ->middleware('permission:hosp_encounter:create');
Route::get('encounters/{id}', [HospEncounterController::class, 'show'])
    ->whereNumber('id')
    ->name('hosp-encounters.show')
    ->middleware('permission:hosp_encounter:view');
Route::post('encounters/{id}/close', [HospEncounterController::class, 'close'])
    ->whereNumber('id')
    ->name('hosp-encounters.close')
    ->middleware('permission:hosp_encounter:edit');
Route::post('encounters/{id}/prescriptions', [HospEncounterController::class, 'addPrescription'])
    ->whereNumber('id')
    ->name('hosp-prescriptions.store')
    ->middleware('permission:hosp_prescription:create');

// --- Catalogs ----------------------------------------------------------------
Route::prefix('departments')->group(function (): void {
    Route::get('/', [HospDepartmentController::class, 'index'])->name('hosp-departments.index')->middleware('permission:hosp_department:view');
    Route::post('/', [HospDepartmentController::class, 'store'])->name('hosp-departments.store')->middleware('permission:hosp_department:create');
    Route::get('/{id}', [HospDepartmentController::class, 'show'])->name('hosp-departments.show')->middleware('permission:hosp_department:view');
    Route::put('/{id}', [HospDepartmentController::class, 'update'])->name('hosp-departments.update')->middleware('permission:hosp_department:edit');
    Route::delete('/{id}', [HospDepartmentController::class, 'destroy'])->name('hosp-departments.destroy')->middleware('permission:hosp_department:delete');
});

Route::prefix('practitioners')->group(function (): void {
    Route::get('/', [HospPractitionerController::class, 'index'])->name('hosp-practitioners.index')->middleware('permission:hosp_practitioner:view');
    Route::post('/', [HospPractitionerController::class, 'store'])->name('hosp-practitioners.store')->middleware('permission:hosp_practitioner:create');
    Route::get('/{id}', [HospPractitionerController::class, 'show'])->name('hosp-practitioners.show')->middleware('permission:hosp_practitioner:view');
    Route::put('/{id}', [HospPractitionerController::class, 'update'])->name('hosp-practitioners.update')->middleware('permission:hosp_practitioner:edit');
    Route::delete('/{id}', [HospPractitionerController::class, 'destroy'])->name('hosp-practitioners.destroy')->middleware('permission:hosp_practitioner:delete');
});

Route::prefix('patients')->group(function (): void {
    Route::get('/', [HospPatientController::class, 'index'])->name('hosp-patients.index')->middleware('permission:hosp_patient:view');
    Route::post('/', [HospPatientController::class, 'store'])->name('hosp-patients.store')->middleware('permission:hosp_patient:create');
    Route::get('/{id}', [HospPatientController::class, 'show'])->name('hosp-patients.show')->middleware('permission:hosp_patient:view');
    Route::put('/{id}', [HospPatientController::class, 'update'])->name('hosp-patients.update')->middleware('permission:hosp_patient:edit');
    Route::delete('/{id}', [HospPatientController::class, 'destroy'])->name('hosp-patients.destroy')->middleware('permission:hosp_patient:delete');
});

Route::prefix('visit-types')->group(function (): void {
    Route::get('/', [HospVisitTypeController::class, 'index'])->name('hosp-visit-types.index')->middleware('permission:hosp_visit_type:view');
    Route::post('/', [HospVisitTypeController::class, 'store'])->name('hosp-visit-types.store')->middleware('permission:hosp_visit_type:create');
    Route::get('/{id}', [HospVisitTypeController::class, 'show'])->name('hosp-visit-types.show')->middleware('permission:hosp_visit_type:view');
    Route::put('/{id}', [HospVisitTypeController::class, 'update'])->name('hosp-visit-types.update')->middleware('permission:hosp_visit_type:edit');
    Route::delete('/{id}', [HospVisitTypeController::class, 'destroy'])->name('hosp-visit-types.destroy')->middleware('permission:hosp_visit_type:delete');
});

// --- Laboratory --------------------------------------------------------------
Route::prefix('lab-tests')->group(function (): void {
    Route::get('/', [HospLabTestController::class, 'index'])->name('hosp-lab-tests.index')->middleware('permission:hosp_lab_test:view');
    Route::post('/', [HospLabTestController::class, 'store'])->name('hosp-lab-tests.store')->middleware('permission:hosp_lab_test:create');
    Route::get('/{id}', [HospLabTestController::class, 'show'])->name('hosp-lab-tests.show')->middleware('permission:hosp_lab_test:view');
    Route::put('/{id}', [HospLabTestController::class, 'update'])->name('hosp-lab-tests.update')->middleware('permission:hosp_lab_test:edit');
    Route::delete('/{id}', [HospLabTestController::class, 'destroy'])->name('hosp-lab-tests.destroy')->middleware('permission:hosp_lab_test:delete');
});

Route::get('lab-orders', [HospLabOrderController::class, 'index'])->name('hosp-lab-orders.index')->middleware('permission:hosp_lab_order:view');
Route::post('lab-orders', [HospLabOrderController::class, 'store'])->name('hosp-lab-orders.store')->middleware('permission:hosp_lab_order:create');
Route::get('lab-orders/{id}', [HospLabOrderController::class, 'show'])->whereNumber('id')->name('hosp-lab-orders.show')->middleware('permission:hosp_lab_order:view');
Route::post('lab-orders/{id}/status', [HospLabOrderController::class, 'setStatus'])->whereNumber('id')->name('hosp-lab-orders.status')->middleware('permission:hosp_lab_order:edit');
Route::post('lab-order-lines/{lineId}/result', [HospLabOrderController::class, 'recordResult'])->whereNumber('lineId')->name('hosp-lab-order-lines.result')->middleware('permission:hosp_lab_order:result');

// --- Wards + IPD admissions --------------------------------------------------
Route::prefix('wards')->group(function (): void {
    Route::get('/', [HospWardController::class, 'index'])->name('hosp-wards.index')->middleware('permission:hosp_ward:view');
    Route::post('/', [HospWardController::class, 'store'])->name('hosp-wards.store')->middleware('permission:hosp_ward:create');
    Route::get('/{id}', [HospWardController::class, 'show'])->whereNumber('id')->name('hosp-wards.show')->middleware('permission:hosp_ward:view');
    Route::put('/{id}', [HospWardController::class, 'update'])->whereNumber('id')->name('hosp-wards.update')->middleware('permission:hosp_ward:edit');
    Route::delete('/{id}', [HospWardController::class, 'destroy'])->whereNumber('id')->name('hosp-wards.destroy')->middleware('permission:hosp_ward:delete');
});

Route::prefix('beds')->group(function (): void {
    Route::get('/', [HospBedController::class, 'index'])->name('hosp-beds.index')->middleware('permission:hosp_bed:view');
    Route::post('/', [HospBedController::class, 'store'])->name('hosp-beds.store')->middleware('permission:hosp_bed:create');
    Route::get('/{id}', [HospBedController::class, 'show'])->whereNumber('id')->name('hosp-beds.show')->middleware('permission:hosp_bed:view');
    Route::put('/{id}', [HospBedController::class, 'update'])->whereNumber('id')->name('hosp-beds.update')->middleware('permission:hosp_bed:edit');
    Route::delete('/{id}', [HospBedController::class, 'destroy'])->whereNumber('id')->name('hosp-beds.destroy')->middleware('permission:hosp_bed:delete');
});

Route::get('occupancy', [HospAdmissionController::class, 'occupancy'])->name('hosp-occupancy')->middleware('permission:hosp_admission:view');
Route::get('admissions', [HospAdmissionController::class, 'index'])->name('hosp-admissions.index')->middleware('permission:hosp_admission:view');
Route::post('admissions', [HospAdmissionController::class, 'store'])->name('hosp-admissions.store')->middleware('permission:hosp_admission:create');
Route::get('admissions/{id}', [HospAdmissionController::class, 'show'])->whereNumber('id')->name('hosp-admissions.show')->middleware('permission:hosp_admission:view');
Route::post('admissions/{id}/transfer', [HospAdmissionController::class, 'transfer'])->whereNumber('id')->name('hosp-admissions.transfer')->middleware('permission:hosp_admission:edit');
Route::post('admissions/{id}/discharge', [HospAdmissionController::class, 'discharge'])->whereNumber('id')->name('hosp-admissions.discharge')->middleware('permission:hosp_admission:discharge');
Route::post('admissions/{id}/cancel', [HospAdmissionController::class, 'cancel'])->whereNumber('id')->name('hosp-admissions.cancel')->middleware('permission:hosp_admission:edit');
