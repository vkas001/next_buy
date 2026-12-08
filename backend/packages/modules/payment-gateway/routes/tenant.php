<?php

// Payment Gateway module — tenant-realm routes (module purchase).
// Loaded by PaymentGatewayServiceProvider::registerTenantRoutes() under the
// tenant middleware stack (throttle:tenant-api, initialize.tenancy.by.header,
// auth:api, ensure.token.tenant.matches, resolve.tenant.scope).
//
// Prefixed with /tenant/payment-gateway to avoid clashing with kernel routes
// (e.g. /tenant/app-modules/manifest owned by AppModuleController).

use Ibiz\Modules\PaymentGateway\Http\Controllers\ModulePurchaseController;
use Illuminate\Support\Facades\Route;

Route::prefix('tenant/payment-gateway')->group(function () {
    // Paid module catalog with plans
    Route::get('/modules', [ModulePurchaseController::class, 'catalog'])
        ->name('payment-gateway.module.catalog');

    // Initiate a module purchase
    Route::post('/modules/{module}/purchase', [ModulePurchaseController::class, 'purchase'])
        ->name('payment-gateway.module.purchase');

    // Tenant payment intent status
    Route::get('/payments/{intent}', [ModulePurchaseController::class, 'intent'])
        ->name('payment-gateway.module.intent');

    // Tenant purchases list
    Route::get('/purchases', [ModulePurchaseController::class, 'purchases'])
        ->name('payment-gateway.module.purchases');

    // Renew a purchase
    Route::post('/purchases/{purchase}/renew', [ModulePurchaseController::class, 'renew'])
        ->name('payment-gateway.module.renew');
});
