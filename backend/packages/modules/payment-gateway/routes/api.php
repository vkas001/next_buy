<?php

// Payment Gateway module — company-realm routes.
// Loaded by ModuleServiceProvider::registerRoutes() under:
//   middleware: auth:api, resolve.tenant.scope, module.enabled:payment-gateway
//   prefix:     api/company/payment-gateway

use Ibiz\Modules\PaymentGateway\Http\Controllers\PaymentGatewaySettingsController;
use Ibiz\Modules\PaymentGateway\Http\Controllers\PaymentIntentController;
use Illuminate\Support\Facades\Route;

Route::prefix('payments')->group(function () {
    Route::get('gateways', [PaymentGatewaySettingsController::class, 'listGateways'])->name('payment-gateway.gateways');
    Route::post('/', [PaymentIntentController::class, 'store'])->name('payment-gateway.payments.store');
    Route::get('/{intent}', [PaymentIntentController::class, 'show'])->name('payment-gateway.payments.show');
    Route::post('/{intent}/verify', [PaymentIntentController::class, 'verify'])->name('payment-gateway.payments.verify');
    Route::post('/{intent}/refund', [PaymentIntentController::class, 'refund'])->name('payment-gateway.payments.refund');
});

Route::prefix('settings')->group(function () {
    Route::get('/', [PaymentGatewaySettingsController::class, 'index'])->name('payment-gateway.settings.index');
    Route::post('/', [PaymentGatewaySettingsController::class, 'store'])->name('payment-gateway.settings.store');
    Route::delete('/{gatewayKey}', [PaymentGatewaySettingsController::class, 'destroy'])->name('payment-gateway.settings.destroy');
});
