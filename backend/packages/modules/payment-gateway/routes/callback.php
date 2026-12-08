<?php

// Payment Gateway module — auth-exempt callback routes.
// Loaded by PaymentGatewayServiceProvider::registerCallbackRoutes() under:
//   middleware: throttle:payment-callback
//   prefix:     api/v2/payments/callback

use Ibiz\Modules\PaymentGateway\Http\Controllers\PaymentCallbackController;
use Illuminate\Support\Facades\Route;

Route::any('/{gateway}', [PaymentCallbackController::class, 'handle'])
    ->where('gateway', '[a-z_]+')
    ->name('payment-gateway.callback');
