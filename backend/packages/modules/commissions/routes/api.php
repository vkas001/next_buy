<?php

// Commissions module routes — registered under module.enabled:commissions
// middleware. The module prefix (api/company/commissions) is applied by
// ModuleServiceProvider.

use Ibiz\Modules\Commissions\Http\Controllers\CommissionEntryController;
use Ibiz\Modules\Commissions\Http\Controllers\CommissionRuleController;
use Ibiz\Modules\Commissions\Http\Controllers\SellerMetricController;
use Illuminate\Support\Facades\Route;

// --- Commission entries (read-only projection) ------------------------------
Route::get('entries', [CommissionEntryController::class, 'index'])
    ->name('commission-entries.index')
    ->middleware('permission:commission:view');
Route::post('entries/generate', [CommissionEntryController::class, 'generate'])
    ->name('commission-entries.generate')
    ->middleware('permission:commission:manage');

// --- Per-seller metrics ------------------------------------------------------
Route::get('seller-metrics', [SellerMetricController::class, 'index'])
    ->name('commission-seller-metrics.index')
    ->middleware('permission:commission:view');

// --- Commission rules (CRUD) -------------------------------------------------
Route::prefix('rules')->group(function (): void {
    Route::get('/', [CommissionRuleController::class, 'index'])->name('commission-rules.index')->middleware('permission:commission:view');
    Route::post('/', [CommissionRuleController::class, 'store'])->name('commission-rules.store')->middleware('permission:commission:manage');
    Route::get('/{id}', [CommissionRuleController::class, 'show'])->name('commission-rules.show')->middleware('permission:commission:view');
    Route::put('/{id}', [CommissionRuleController::class, 'update'])->name('commission-rules.update')->middleware('permission:commission:manage');
    Route::delete('/{id}', [CommissionRuleController::class, 'destroy'])->name('commission-rules.destroy')->middleware('permission:commission:manage');
});
