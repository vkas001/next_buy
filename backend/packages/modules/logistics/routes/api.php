<?php

// Logistics module routes — registered under the module.enabled:logistics
// middleware. The module prefix (api/company/logistics) is applied by
// ModuleServiceProvider.

use Ibiz\Modules\Logistics\Http\Controllers\LogCarrierController;
use Ibiz\Modules\Logistics\Http\Controllers\LogShipmentController;
use Illuminate\Support\Facades\Route;

// --- Shipments (lifecycle) ---------------------------------------------------
Route::get('/', [LogShipmentController::class, 'index'])
    ->name('logistics.shipments.index')
    ->middleware('permission:log_shipment:view');
Route::post('/', [LogShipmentController::class, 'store'])
    ->name('logistics.shipments.store')
    ->middleware('permission:log_shipment:create');
Route::get('/{id}', [LogShipmentController::class, 'show'])
    ->whereNumber('id')
    ->name('logistics.shipments.show')
    ->middleware('permission:log_shipment:view');

Route::post('/{id}/dispatch', [LogShipmentController::class, 'dispatch'])
    ->whereNumber('id')
    ->name('logistics.shipments.dispatch')
    ->middleware('permission:log_shipment:dispatch');
Route::post('/{id}/events', [LogShipmentController::class, 'addEvent'])
    ->whereNumber('id')
    ->name('logistics.shipments.events.store')
    ->middleware('permission:log_shipment:event');
Route::post('/{id}/deliver', [LogShipmentController::class, 'deliver'])
    ->whereNumber('id')
    ->name('logistics.shipments.deliver')
    ->middleware('permission:log_shipment:deliver');
Route::post('/{id}/cancel', [LogShipmentController::class, 'cancel'])
    ->whereNumber('id')
    ->name('logistics.shipments.cancel')
    ->middleware('permission:log_shipment:cancel');

// --- Carriers (catalog) ------------------------------------------------------
Route::prefix('carriers')->group(function (): void {
    Route::get('/', [LogCarrierController::class, 'index'])->name('log-carriers.index')->middleware('permission:log_carrier:view');
    Route::post('/', [LogCarrierController::class, 'store'])->name('log-carriers.store')->middleware('permission:log_carrier:create');
    Route::get('/{id}', [LogCarrierController::class, 'show'])->name('log-carriers.show')->middleware('permission:log_carrier:view');
    Route::put('/{id}', [LogCarrierController::class, 'update'])->name('log-carriers.update')->middleware('permission:log_carrier:edit');
    Route::delete('/{id}', [LogCarrierController::class, 'destroy'])->name('log-carriers.destroy')->middleware('permission:log_carrier:delete');
});
