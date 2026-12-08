<?php

use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Health endpoints (no auth, no tenancy)
require __DIR__.'/api/health.php';

// Central auth routes (no tenancy middleware)
require __DIR__.'/api/auth.php';

// Central admin routes (protected)
require __DIR__.'/api/central.php';

// Tenant auth routes (with tenancy middleware)
require __DIR__.'/api/tenant-auth.php';

// Tenant protected routes (with tenancy middleware)
require __DIR__.'/api/tenant.php';

// Broadcast channel authorization callbacks. In Laravel 11 the framework only
// loads routes/channels.php when `channels:` is passed to withRouting() — this
// app does not, so we require it explicitly so Broadcast::auth() has the
// tenant/company/central channel guards to evaluate.
require __DIR__.'/channels.php';

// Broadcasting channel authorization (Pusher/Reverb protocol).
// Uses the framework's BroadcastController (@authenticate), which runs the
// channels.php callbacks and produces the correct {auth: key:hmac} response.
// The api group already applies the /api prefix; we only need to override the
// default 'web' middleware (which would add session+CSRF) with CORS, broadcast
// tenancy bootstrap, Passport API auth, and the token<->tenant binding check.
//
// ensure.token.tenant.matches runs AFTER auth:api so $request->user() is
// resolved; it enforces the token's tenant_id claim against the tenancy
// initialized from the channel name (InitializeTenancyForBroadcast), closing
// the cross-tenant/cross-tier channel-subscription hole (C1).
Broadcast::routes([
    'middleware' => [
        HandleCors::class,
        'initialize.tenancy.broadcast',
        'auth:api',
        'ensure.token.tenant.matches',
    ],
]);
