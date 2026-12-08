<?php

declare(strict_types=1);

// Integrations module — inbound device routes (host-bound + device HMAC).
// Loaded by IntegrationsServiceProvider::registerIngestRoutes() under:
//   middleware: throttle:integration-ingest, ResolveIntegrationHost, VerifyDeviceSignature
//   prefix:     api/company/integrations

use Ibiz\Modules\Integrations\Http\Controllers\IntegrationIngestController;
use Illuminate\Support\Facades\Route;

Route::post('ingest/attendance', [IntegrationIngestController::class, 'attendance'])
    ->name('integrations.ingest.attendance');

Route::post('ingest/heartbeat', [IntegrationIngestController::class, 'heartbeat'])
    ->name('integrations.ingest.heartbeat');
