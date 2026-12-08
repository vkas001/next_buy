<?php

// Gaming Zone module routes — registered under module.enabled:gaming-zone
// middleware. The module prefix (api/company/gaming-zone) is applied by
// ModuleServiceProvider.

use Ibiz\Modules\GamingZone\Http\Controllers\GzMemberController;
use Ibiz\Modules\GamingZone\Http\Controllers\GzSessionController;
use Ibiz\Modules\GamingZone\Http\Controllers\GzStationController;
use Illuminate\Support\Facades\Route;

// --- Sessions (timed lifecycle) ---------------------------------------------
Route::get('sessions', [GzSessionController::class, 'index'])
    ->name('gz-sessions.index')
    ->middleware('permission:gz_session:view');
Route::post('sessions', [GzSessionController::class, 'store'])
    ->name('gz-sessions.store')
    ->middleware('permission:gz_session:start');
Route::get('sessions/{id}', [GzSessionController::class, 'show'])
    ->whereNumber('id')
    ->name('gz-sessions.show')
    ->middleware('permission:gz_session:view');
Route::post('sessions/{id}/end', [GzSessionController::class, 'end'])
    ->whereNumber('id')
    ->name('gz-sessions.end')
    ->middleware('permission:gz_session:end');
Route::post('sessions/{id}/cancel', [GzSessionController::class, 'cancel'])
    ->whereNumber('id')
    ->name('gz-sessions.cancel')
    ->middleware('permission:gz_session:cancel');

// --- Stations ----------------------------------------------------------------
Route::prefix('stations')->group(function (): void {
    Route::get('/', [GzStationController::class, 'index'])->name('gz-stations.index')->middleware('permission:gz_station:view');
    Route::post('/', [GzStationController::class, 'store'])->name('gz-stations.store')->middleware('permission:gz_station:create');
    Route::get('/{id}', [GzStationController::class, 'show'])->name('gz-stations.show')->middleware('permission:gz_station:view');
    Route::put('/{id}', [GzStationController::class, 'update'])->name('gz-stations.update')->middleware('permission:gz_station:edit');
    Route::delete('/{id}', [GzStationController::class, 'destroy'])->name('gz-stations.destroy')->middleware('permission:gz_station:delete');
});

// --- Members -----------------------------------------------------------------
Route::prefix('members')->group(function (): void {
    Route::get('/', [GzMemberController::class, 'index'])->name('gz-members.index')->middleware('permission:gz_member:view');
    Route::post('/', [GzMemberController::class, 'store'])->name('gz-members.store')->middleware('permission:gz_member:create');
    Route::get('/{id}', [GzMemberController::class, 'show'])->name('gz-members.show')->middleware('permission:gz_member:view');
    Route::put('/{id}', [GzMemberController::class, 'update'])->name('gz-members.update')->middleware('permission:gz_member:edit');
    Route::delete('/{id}', [GzMemberController::class, 'destroy'])->name('gz-members.destroy')->middleware('permission:gz_member:delete');
    Route::post('/{id}/top-up', [GzMemberController::class, 'topUp'])->name('gz-members.top-up')->middleware('permission:gz_member:topup');
});
