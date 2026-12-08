<?php

// Payment Gateway module — central admin routes.
// Loaded by PaymentGatewayServiceProvider::registerCentralRoutes() under the
// central middleware stack (auth:api, ensure.token.tenant.matches,
// throttle:central-admin).

use Ibiz\Modules\PaymentGateway\Http\Controllers\CentralPaymentGatewayController;
use Illuminate\Support\Facades\Route;

Route::prefix('payment-gateways')->group(function () {
    Route::get('/', [CentralPaymentGatewayController::class, 'index'])
        ->name('payment-gateway.central.index');
    Route::get('/{gatewayKey}', [CentralPaymentGatewayController::class, 'show'])
        ->name('payment-gateway.central.show');
    Route::put('/{gatewayKey}', [CentralPaymentGatewayController::class, 'update'])
        ->name('payment-gateway.central.update');
});
