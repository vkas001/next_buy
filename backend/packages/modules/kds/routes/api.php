<?php

// KDS module routes — registered under module.enabled:kds middleware. The
// module prefix (api/company/kds) is applied by ModuleServiceProvider.

use Ibiz\Modules\Kds\Http\Controllers\KdsStationController;
use Ibiz\Modules\Kds\Http\Controllers\KdsTicketController;
use Illuminate\Support\Facades\Route;

// --- Board (tickets) ---------------------------------------------------------
Route::get('tickets', [KdsTicketController::class, 'index'])
    ->name('kds-tickets.index')
    ->middleware('permission:kds:view');
Route::post('tickets', [KdsTicketController::class, 'store'])
    ->name('kds-tickets.store')
    ->middleware('permission:kds:manage');
Route::get('tickets/{id}', [KdsTicketController::class, 'show'])
    ->whereNumber('id')
    ->name('kds-tickets.show')
    ->middleware('permission:kds:view');
Route::post('tickets/{id}/status', [KdsTicketController::class, 'transition'])
    ->whereNumber('id')
    ->name('kds-tickets.status')
    ->middleware('permission:kds:manage');
Route::post('tickets/{id}/items/{itemId}/status', [KdsTicketController::class, 'itemStatus'])
    ->whereNumber('id')
    ->whereNumber('itemId')
    ->name('kds-tickets.items.status')
    ->middleware('permission:kds:manage');

// --- Stations (kitchen / bar routing) ---------------------------------------
Route::prefix('stations')->group(function (): void {
    Route::get('/', [KdsStationController::class, 'index'])->name('kds-stations.index')->middleware('permission:kds:view');
    Route::post('/', [KdsStationController::class, 'store'])->name('kds-stations.store')->middleware('permission:kds:manage');
    Route::get('/{id}', [KdsStationController::class, 'show'])->name('kds-stations.show')->middleware('permission:kds:view');
    Route::put('/{id}', [KdsStationController::class, 'update'])->name('kds-stations.update')->middleware('permission:kds:manage');
    Route::delete('/{id}', [KdsStationController::class, 'destroy'])->name('kds-stations.destroy')->middleware('permission:kds:manage');
});
