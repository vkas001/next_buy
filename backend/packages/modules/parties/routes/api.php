<?php

// Parties module routes — registered under module.enabled:parties middleware.
// Routes are loaded by PartiesServiceProvider::registerRoutes(). The module
// prefix (api/company/parties) is applied by ModuleServiceProvider.

use Ibiz\Modules\Parties\Http\Controllers\PartyProfileController;
use Ibiz\Modules\Parties\Http\Controllers\PartyTypeController;
use Illuminate\Support\Facades\Route;

Route::get('party-types', PartyTypeController::class)
    ->name('party-types.index')
    ->middleware('permission:party_profile:view');

Route::prefix('party-profiles')->group(function (): void {
    Route::get('/', [PartyProfileController::class, 'index'])
        ->name('party-profiles.index')
        ->middleware('permission:party_profile:view');
    Route::post('/', [PartyProfileController::class, 'store'])
        ->name('party-profiles.store')
        ->middleware('permission:party_profile:create');
    Route::get('/{id}', [PartyProfileController::class, 'show'])
        ->name('party-profiles.show')
        ->middleware('permission:party_profile:view');
    Route::put('/{id}', [PartyProfileController::class, 'update'])
        ->name('party-profiles.update')
        ->middleware('permission:party_profile:edit');
    Route::delete('/{id}', [PartyProfileController::class, 'destroy'])
        ->name('party-profiles.destroy')
        ->middleware('permission:party_profile:delete');
});
