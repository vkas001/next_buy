<?php

// Loyalty module routes — registered under module.enabled:loyalty middleware.
// The module prefix (api/company/loyalty) is applied by ModuleServiceProvider.

use Ibiz\Modules\Loyalty\Http\Controllers\LoyaltyAccountController;
use Ibiz\Modules\Loyalty\Http\Controllers\LoyaltyRewardController;
use Illuminate\Support\Facades\Route;

// --- Accounts + points ledger -------------------------------------------------
Route::prefix('accounts')->group(function (): void {
    Route::get('/', [LoyaltyAccountController::class, 'index'])->name('loyalty-accounts.index')->middleware('permission:loyalty:view');
    Route::post('/', [LoyaltyAccountController::class, 'store'])->name('loyalty-accounts.store')->middleware('permission:loyalty:manage');
    Route::get('/{id}', [LoyaltyAccountController::class, 'show'])->name('loyalty-accounts.show')->middleware('permission:loyalty:view');
    Route::put('/{id}', [LoyaltyAccountController::class, 'update'])->name('loyalty-accounts.update')->middleware('permission:loyalty:manage');
    Route::delete('/{id}', [LoyaltyAccountController::class, 'destroy'])->name('loyalty-accounts.destroy')->middleware('permission:loyalty:manage');
    Route::get('/{id}/entries', [LoyaltyAccountController::class, 'entries'])->name('loyalty-accounts.entries')->middleware('permission:loyalty:view');
    Route::post('/{id}/redeem', [LoyaltyAccountController::class, 'redeem'])->name('loyalty-accounts.redeem')->middleware('permission:loyalty:manage');
});

// --- Rewards ------------------------------------------------------------------
Route::prefix('rewards')->group(function (): void {
    Route::get('/', [LoyaltyRewardController::class, 'index'])->name('loyalty-rewards.index')->middleware('permission:loyalty:view');
    Route::post('/', [LoyaltyRewardController::class, 'store'])->name('loyalty-rewards.store')->middleware('permission:loyalty:manage');
    Route::get('/{id}', [LoyaltyRewardController::class, 'show'])->name('loyalty-rewards.show')->middleware('permission:loyalty:view');
    Route::put('/{id}', [LoyaltyRewardController::class, 'update'])->name('loyalty-rewards.update')->middleware('permission:loyalty:manage');
    Route::delete('/{id}', [LoyaltyRewardController::class, 'destroy'])->name('loyalty-rewards.destroy')->middleware('permission:loyalty:manage');
});
