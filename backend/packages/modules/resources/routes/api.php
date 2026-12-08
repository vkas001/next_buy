<?php

// Resources module routes — registered under module.enabled:resources
// middleware. The module prefix (api/company/resources) is applied by
// ModuleServiceProvider.

use Ibiz\Modules\Resources\Http\Controllers\ResourceAllocationController;
use Ibiz\Modules\Resources\Http\Controllers\ResourceController;
use Ibiz\Modules\Resources\Http\Controllers\ResourceTypeController;
use Illuminate\Support\Facades\Route;

// --- Resource types (configurable unit kinds) -------------------------------
Route::prefix('resource-types')->group(function (): void {
    Route::get('/', [ResourceTypeController::class, 'index'])->name('resource-types.index')->middleware('permission:resource:view');
    Route::post('/', [ResourceTypeController::class, 'store'])->name('resource-types.store')->middleware('permission:resource:manage');
    Route::get('/{id}', [ResourceTypeController::class, 'show'])->name('resource-types.show')->middleware('permission:resource:view');
    Route::put('/{id}', [ResourceTypeController::class, 'update'])->name('resource-types.update')->middleware('permission:resource:manage');
    Route::delete('/{id}', [ResourceTypeController::class, 'destroy'])->name('resource-types.destroy')->middleware('permission:resource:manage');
});

// --- Resources (assignable units, hierarchical) -----------------------------
Route::prefix('resources')->group(function (): void {
    Route::get('/', [ResourceController::class, 'index'])->name('resources.index')->middleware('permission:resource:view');
    Route::post('/', [ResourceController::class, 'store'])->name('resources.store')->middleware('permission:resource:manage');
    Route::get('/{id}', [ResourceController::class, 'show'])->name('resources.show')->middleware('permission:resource:view');
    Route::put('/{id}', [ResourceController::class, 'update'])->name('resources.update')->middleware('permission:resource:manage');
    Route::delete('/{id}', [ResourceController::class, 'destroy'])->name('resources.destroy')->middleware('permission:resource:manage');
});

// --- Allocations (time-boxed bookings) --------------------------------------
Route::prefix('allocations')->group(function (): void {
    Route::get('/', [ResourceAllocationController::class, 'index'])->name('resource-allocations.index')->middleware('permission:resource:view');
    Route::post('/', [ResourceAllocationController::class, 'store'])->name('resource-allocations.store')->middleware('permission:resource:manage');
    Route::get('/{id}', [ResourceAllocationController::class, 'show'])->name('resource-allocations.show')->middleware('permission:resource:view');
    Route::post('/{id}/release', [ResourceAllocationController::class, 'release'])->name('resource-allocations.release')->middleware('permission:resource:manage');
});
