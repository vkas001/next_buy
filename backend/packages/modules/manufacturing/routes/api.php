<?php

// Manufacturing module routes — registered under module.enabled:manufacturing
// middleware. The module prefix (api/company/manufacturing) is applied by
// ModuleServiceProvider.

use Ibiz\Modules\Manufacturing\Http\Controllers\MfgBomController;
use Ibiz\Modules\Manufacturing\Http\Controllers\MfgProductionOrderController;
use Illuminate\Support\Facades\Route;

// --- Bills of materials (CRUD with nested lines) ----------------------------
Route::prefix('boms')->group(function (): void {
    Route::get('/', [MfgBomController::class, 'index'])
        ->name('mfg-boms.index')
        ->middleware('permission:mfg_bom:view');
    Route::post('/', [MfgBomController::class, 'store'])
        ->name('mfg-boms.store')
        ->middleware('permission:mfg_bom:create');
    Route::get('/{id}', [MfgBomController::class, 'show'])
        ->whereNumber('id')
        ->name('mfg-boms.show')
        ->middleware('permission:mfg_bom:view');
    Route::put('/{id}', [MfgBomController::class, 'update'])
        ->whereNumber('id')
        ->name('mfg-boms.update')
        ->middleware('permission:mfg_bom:edit');
    Route::delete('/{id}', [MfgBomController::class, 'destroy'])
        ->whereNumber('id')
        ->name('mfg-boms.destroy')
        ->middleware('permission:mfg_bom:delete');
});

// --- Production orders (create from BOM + lifecycle) ------------------------
Route::prefix('production-orders')->group(function (): void {
    Route::get('/', [MfgProductionOrderController::class, 'index'])
        ->name('mfg-production-orders.index')
        ->middleware('permission:mfg_production_order:view');
    Route::post('/', [MfgProductionOrderController::class, 'store'])
        ->name('mfg-production-orders.store')
        ->middleware('permission:mfg_production_order:create');
    Route::get('/{id}', [MfgProductionOrderController::class, 'show'])
        ->whereNumber('id')
        ->name('mfg-production-orders.show')
        ->middleware('permission:mfg_production_order:view');

    Route::post('/{id}/start', [MfgProductionOrderController::class, 'start'])
        ->whereNumber('id')
        ->name('mfg-production-orders.start')
        ->middleware('permission:mfg_production_order:start');
    Route::post('/{id}/produce', [MfgProductionOrderController::class, 'produce'])
        ->whereNumber('id')
        ->name('mfg-production-orders.produce')
        ->middleware('permission:mfg_production_order:produce');
    Route::post('/{id}/complete', [MfgProductionOrderController::class, 'complete'])
        ->whereNumber('id')
        ->name('mfg-production-orders.complete')
        ->middleware('permission:mfg_production_order:complete');
    Route::post('/{id}/cancel', [MfgProductionOrderController::class, 'cancel'])
        ->whereNumber('id')
        ->name('mfg-production-orders.cancel')
        ->middleware('permission:mfg_production_order:cancel');
});
