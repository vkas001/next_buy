<?php

declare(strict_types=1);

// Integrations module — company-realm management routes.
// Loaded by ModuleServiceProvider::registerRoutes() under:
//   middleware: auth:api, resolve.tenant.scope, module.enabled:integrations
//   prefix:     api/company/integrations

use Ibiz\Modules\Integrations\Http\Controllers\IntegrationDeviceController;
use Ibiz\Modules\Integrations\Http\Controllers\IntegrationDeviceModelController;
use Ibiz\Modules\Integrations\Http\Controllers\IntegrationIngestLogController;
use Ibiz\Modules\Integrations\Http\Controllers\IntegrationProviderController;
use Illuminate\Support\Facades\Route;

Route::get('providers', [IntegrationProviderController::class, 'index'])
    ->middleware('permission:integration:device:view')
    ->name('integrations.providers.index');

Route::get('device-models', [IntegrationDeviceModelController::class, 'index'])
    ->middleware('permission:integration:device:view')
    ->name('integrations.device-models.index');

Route::get('devices', [IntegrationDeviceController::class, 'index'])
    ->middleware('permission:integration:device:view')
    ->name('integrations.devices.index');

Route::post('devices', [IntegrationDeviceController::class, 'store'])
    ->middleware('permission:integration:device:manage')
    ->name('integrations.devices.store');

Route::get('devices/{device}', [IntegrationDeviceController::class, 'show'])
    ->middleware('permission:integration:device:view')
    ->name('integrations.devices.show');

Route::put('devices/{device}', [IntegrationDeviceController::class, 'update'])
    ->middleware('permission:integration:device:manage')
    ->name('integrations.devices.update');

Route::delete('devices/{device}', [IntegrationDeviceController::class, 'destroy'])
    ->middleware('permission:integration:device:manage')
    ->name('integrations.devices.destroy');

Route::post('devices/{device}/rotate-key', [IntegrationDeviceController::class, 'rotateKey'])
    ->middleware('permission:integration:device:rotate_key')
    ->name('integrations.devices.rotate-key');

Route::post('devices/{device}/test-connection', [IntegrationDeviceController::class, 'testConnection'])
    ->middleware('permission:integration:device:manage')
    ->name('integrations.devices.test-connection');

Route::get('ingest-logs', [IntegrationIngestLogController::class, 'index'])
    ->middleware('permission:integration:log:view')
    ->name('integrations.ingest-logs.index');
