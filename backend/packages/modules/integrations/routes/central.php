<?php

declare(strict_types=1);

// Integrations module — central admin routes (provider definitions catalog).
// Loaded by IntegrationsServiceProvider::registerCentralRoutes() under:
//   middleware: auth:api, ensure.token.tenant.matches, throttle:central-admin
//   prefix:     api/central/integrations

use Ibiz\Modules\Integrations\Http\Controllers\Central\IntegrationDefinitionController;
use Illuminate\Support\Facades\Route;

Route::get('definitions', [IntegrationDefinitionController::class, 'index'])
    ->middleware('permission:integration:definition:view')
    ->name('integrations.definitions.index');

Route::post('definitions', [IntegrationDefinitionController::class, 'store'])
    ->middleware('permission:integration:definition:manage')
    ->name('integrations.definitions.store');

Route::put('definitions/{definition}', [IntegrationDefinitionController::class, 'update'])
    ->middleware('permission:integration:definition:manage')
    ->name('integrations.definitions.update');

Route::delete('definitions/{definition}', [IntegrationDefinitionController::class, 'destroy'])
    ->middleware('permission:integration:definition:manage')
    ->name('integrations.definitions.destroy');
