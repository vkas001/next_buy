<?php

declare(strict_types=1);

// Warehouse module routes. Registered by WarehouseServiceProvider under the
// module middleware stack (throttle:tenant-api, tenancy, auth:api, token
// binding, resolve.tenant.scope, module.enabled:warehouse) with the prefix
// api/company/warehouse. Every route is gated by a wh_* permission.

use Ibiz\Modules\Warehouse\Http\Controllers\CrossDockController;
use Ibiz\Modules\Warehouse\Http\Controllers\PickWaveController;
use Ibiz\Modules\Warehouse\Http\Controllers\PutawayRuleController;
use Ibiz\Modules\Warehouse\Http\Controllers\ShrinkageReasonController;
use Ibiz\Modules\Warehouse\Http\Controllers\StockCountController;
use Ibiz\Modules\Warehouse\Http\Controllers\WarehouseLocationController;
use Illuminate\Support\Facades\Route;

// --- Locations (hierarchical tree) ------------------------------------------
Route::prefix('locations')->group(function (): void {
    Route::get('/', [WarehouseLocationController::class, 'index'])->name('wh-locations.index')->middleware('permission:wh_location:view');
    Route::post('/', [WarehouseLocationController::class, 'store'])->name('wh-locations.store')->middleware('permission:wh_location:create');
    Route::get('/{id}', [WarehouseLocationController::class, 'show'])->whereNumber('id')->name('wh-locations.show')->middleware('permission:wh_location:view');
    Route::put('/{id}', [WarehouseLocationController::class, 'update'])->whereNumber('id')->name('wh-locations.update')->middleware('permission:wh_location:edit');
    Route::delete('/{id}', [WarehouseLocationController::class, 'destroy'])->whereNumber('id')->name('wh-locations.destroy')->middleware('permission:wh_location:delete');
});

// --- Directed putaway rules -------------------------------------------------
Route::prefix('putaway-rules')->group(function (): void {
    Route::get('/', [PutawayRuleController::class, 'index'])->name('wh-putaway-rules.index')->middleware('permission:wh_putaway:view');
    Route::post('/', [PutawayRuleController::class, 'store'])->name('wh-putaway-rules.store')->middleware('permission:wh_putaway:create');
    Route::post('/resolve', [PutawayRuleController::class, 'resolve'])->name('wh-putaway-rules.resolve')->middleware('permission:wh_putaway:view');
    Route::get('/{id}', [PutawayRuleController::class, 'show'])->whereNumber('id')->name('wh-putaway-rules.show')->middleware('permission:wh_putaway:view');
    Route::put('/{id}', [PutawayRuleController::class, 'update'])->whereNumber('id')->name('wh-putaway-rules.update')->middleware('permission:wh_putaway:edit');
    Route::delete('/{id}', [PutawayRuleController::class, 'destroy'])->whereNumber('id')->name('wh-putaway-rules.destroy')->middleware('permission:wh_putaway:delete');
});

// --- Pick waves / picklists -------------------------------------------------
Route::prefix('waves')->group(function (): void {
    Route::get('/', [PickWaveController::class, 'index'])->name('wh-waves.index')->middleware('permission:wh_wave:view');
    Route::post('/', [PickWaveController::class, 'store'])->name('wh-waves.store')->middleware('permission:wh_wave:create');
    Route::get('/{id}', [PickWaveController::class, 'show'])->whereNumber('id')->name('wh-waves.show')->middleware('permission:wh_wave:view');
    Route::post('/{id}/release', [PickWaveController::class, 'release'])->whereNumber('id')->name('wh-waves.release')->middleware('permission:wh_wave:release');
    Route::post('/{id}/complete', [PickWaveController::class, 'complete'])->whereNumber('id')->name('wh-waves.complete')->middleware('permission:wh_wave:complete');
    Route::post('/{id}/cancel', [PickWaveController::class, 'cancel'])->whereNumber('id')->name('wh-waves.cancel')->middleware('permission:wh_wave:complete');
});
Route::post('pick-tasks/{id}/pick', [PickWaveController::class, 'pickTask'])
    ->whereNumber('id')
    ->name('wh-pick-tasks.pick')
    ->middleware('permission:wh_wave:complete');

// --- Cross-docking ----------------------------------------------------------
Route::prefix('cross-dock-records')->group(function (): void {
    Route::get('/', [CrossDockController::class, 'index'])->name('wh-cross-dock-records.index')->middleware('permission:wh_crossdock:view');
    Route::post('/', [CrossDockController::class, 'store'])->name('wh-cross-dock-records.store')->middleware('permission:wh_crossdock:create');
    Route::get('/{id}', [CrossDockController::class, 'show'])->whereNumber('id')->name('wh-cross-dock-records.show')->middleware('permission:wh_crossdock:view');
    Route::post('/{id}/complete', [CrossDockController::class, 'complete'])->whereNumber('id')->name('wh-cross-dock-records.complete')->middleware('permission:wh_crossdock:complete');
});

// --- Shrinkage reason taxonomy ----------------------------------------------
Route::prefix('shrinkage-reasons')->group(function (): void {
    Route::get('/', [ShrinkageReasonController::class, 'index'])->name('wh-shrinkage-reasons.index')->middleware('permission:wh_reason:view');
    Route::post('/', [ShrinkageReasonController::class, 'store'])->name('wh-shrinkage-reasons.store')->middleware('permission:wh_reason:create');
    Route::get('/{id}', [ShrinkageReasonController::class, 'show'])->whereNumber('id')->name('wh-shrinkage-reasons.show')->middleware('permission:wh_reason:view');
    Route::put('/{id}', [ShrinkageReasonController::class, 'update'])->whereNumber('id')->name('wh-shrinkage-reasons.update')->middleware('permission:wh_reason:edit');
    Route::delete('/{id}', [ShrinkageReasonController::class, 'destroy'])->whereNumber('id')->name('wh-shrinkage-reasons.destroy')->middleware('permission:wh_reason:delete');
});

// --- Cycle counting / ABC ---------------------------------------------------
Route::get('abc-classification', [StockCountController::class, 'abc'])
    ->name('wh-abc-classification.index')
    ->middleware('permission:wh_count:view');
Route::prefix('stock-counts')->group(function (): void {
    Route::get('/', [StockCountController::class, 'index'])->name('wh-stock-counts.index')->middleware('permission:wh_count:view');
    Route::post('/', [StockCountController::class, 'store'])->name('wh-stock-counts.store')->middleware('permission:wh_count:create');
    Route::get('/{id}', [StockCountController::class, 'show'])->whereNumber('id')->name('wh-stock-counts.show')->middleware('permission:wh_count:view');
    Route::post('/{id}/lines', [StockCountController::class, 'recordLine'])->whereNumber('id')->name('wh-stock-counts.lines.store')->middleware('permission:wh_count:count');
    Route::post('/{id}/approve', [StockCountController::class, 'approve'])->whereNumber('id')->name('wh-stock-counts.approve')->middleware('permission:wh_count:approve');
    Route::post('/{id}/reject', [StockCountController::class, 'reject'])->whereNumber('id')->name('wh-stock-counts.reject')->middleware('permission:wh_count:approve');
});
