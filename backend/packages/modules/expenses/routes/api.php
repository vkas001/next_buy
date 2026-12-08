<?php

// Expenses module routes — registered under module.enabled:expenses middleware.
// The module prefix (api/company/expenses) is applied by ModuleServiceProvider.

use Ibiz\Modules\Expenses\Http\Controllers\ExpClaimController;
use Illuminate\Support\Facades\Route;

Route::prefix('claims')->group(function (): void {
    Route::get('/', [ExpClaimController::class, 'index'])->name('exp-claims.index')->middleware('permission:exp_claim:view');
    Route::post('/', [ExpClaimController::class, 'store'])->name('exp-claims.store')->middleware('permission:exp_claim:manage');
    Route::get('/{id}', [ExpClaimController::class, 'show'])->name('exp-claims.show')->middleware('permission:exp_claim:view');
    Route::post('/{id}/submit', [ExpClaimController::class, 'submit'])->name('exp-claims.submit')->middleware('permission:exp_claim:manage');
    Route::post('/{id}/approve', [ExpClaimController::class, 'approve'])->name('exp-claims.approve')->middleware('permission:exp_claim:manage');
    Route::post('/{id}/reject', [ExpClaimController::class, 'reject'])->name('exp-claims.reject')->middleware('permission:exp_claim:manage');
    Route::post('/{id}/pay', [ExpClaimController::class, 'pay'])->name('exp-claims.pay')->middleware('permission:exp_claim:manage');
});
