<?php

// Pharmacy module routes — registered under module.enabled:pharmacy
// middleware. The module prefix (api/company/pharmacy) is applied by
// ModuleServiceProvider.

use Ibiz\Modules\Pharmacy\Http\Controllers\PharmBatchController;
use Ibiz\Modules\Pharmacy\Http\Controllers\PharmDispenseController;
use Ibiz\Modules\Pharmacy\Http\Controllers\PharmDrugController;
use Ibiz\Modules\Pharmacy\Http\Controllers\PharmReportController;
use Illuminate\Support\Facades\Route;

// --- Drug catalog ------------------------------------------------------------
Route::prefix('drugs')->group(function (): void {
    Route::get('/', [PharmDrugController::class, 'index'])->name('pharm-drugs.index')->middleware('permission:pharm_drug:view');
    Route::post('/', [PharmDrugController::class, 'store'])->name('pharm-drugs.store')->middleware('permission:pharm_drug:create');
    Route::get('/{id}', [PharmDrugController::class, 'show'])->whereNumber('id')->name('pharm-drugs.show')->middleware('permission:pharm_drug:view');
    Route::put('/{id}', [PharmDrugController::class, 'update'])->whereNumber('id')->name('pharm-drugs.update')->middleware('permission:pharm_drug:edit');
    Route::delete('/{id}', [PharmDrugController::class, 'destroy'])->whereNumber('id')->name('pharm-drugs.destroy')->middleware('permission:pharm_drug:delete');
});

// --- Batch / expiry stock ----------------------------------------------------
Route::prefix('batches')->group(function (): void {
    Route::get('/', [PharmBatchController::class, 'index'])->name('pharm-batches.index')->middleware('permission:pharm_batch:view');
    Route::post('/', [PharmBatchController::class, 'store'])->name('pharm-batches.store')->middleware('permission:pharm_batch:create');
    Route::get('/{id}', [PharmBatchController::class, 'show'])->whereNumber('id')->name('pharm-batches.show')->middleware('permission:pharm_batch:view');
    Route::put('/{id}', [PharmBatchController::class, 'update'])->whereNumber('id')->name('pharm-batches.update')->middleware('permission:pharm_batch:edit');
    Route::delete('/{id}', [PharmBatchController::class, 'destroy'])->whereNumber('id')->name('pharm-batches.destroy')->middleware('permission:pharm_batch:delete');
    Route::post('/{id}/add-stock', [PharmBatchController::class, 'addStock'])->whereNumber('id')->name('pharm-batches.add-stock')->middleware('permission:pharm_batch:edit');
});

// --- Dispensing (FEFO) -------------------------------------------------------
Route::prefix('dispenses')->group(function (): void {
    Route::get('/', [PharmDispenseController::class, 'index'])->name('pharm-dispenses.index')->middleware('permission:pharm_dispense:view');
    Route::post('/', [PharmDispenseController::class, 'store'])->name('pharm-dispenses.store')->middleware('permission:pharm_dispense:create');
    Route::get('/{id}', [PharmDispenseController::class, 'show'])->whereNumber('id')->name('pharm-dispenses.show')->middleware('permission:pharm_dispense:view');
    Route::post('/{id}/dispense', [PharmDispenseController::class, 'dispense'])->whereNumber('id')->name('pharm-dispenses.dispense')->middleware('permission:pharm_dispense:dispense');
    Route::post('/{id}/return', [PharmDispenseController::class, 'returnDispense'])->whereNumber('id')->name('pharm-dispenses.return')->middleware('permission:pharm_dispense:return');
});

// --- Reports (read-only) -----------------------------------------------------
Route::prefix('reports')->group(function (): void {
    Route::get('/expiry', [PharmReportController::class, 'expiry'])->name('pharm-reports.expiry')->middleware('permission:pharm_report:expiry');
    Route::get('/controlled', [PharmReportController::class, 'controlled'])->name('pharm-reports.controlled')->middleware('permission:pharm_report:controlled');
});
