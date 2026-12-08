<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanyAuthController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

// Tenant domain routes (with tenancy middleware)
Route::middleware([
    'throttle:auth',
    'initialize.tenancy.by.header',
])->prefix('tenant/auth')->group(function () {
    // Note: there is no /register — management users are created by tenant
    // admins via POST /api/tenant/users (see ManagementUserController).
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/confirm-session', [AuthController::class, 'confirmSession']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    Route::post('/2fa/verify', [TwoFactorController::class, 'verify']);
});

// Employee (company-DB) auth — host-bound only (design D1/D9).
Route::middleware([
    'throttle:auth',
    'initialize.tenancy.by.header',
])->prefix('tenant/company-auth')->group(function () {
    Route::post('/login', [CompanyAuthController::class, 'login']);
    Route::post('/confirm-session', [CompanyAuthController::class, 'confirmSession']);
    Route::post('/logout', [CompanyAuthController::class, 'logout'])->middleware([
        'auth:api', 'ensure.token.tenant.matches', 'ensure.session.current',
    ]);
    Route::get('/me', [CompanyAuthController::class, 'me'])->middleware([
        'auth:api', 'ensure.token.tenant.matches', 'ensure.session.current',
    ]);
    Route::post('/verify-password', [CompanyAuthController::class, 'verifyPassword'])->middleware([
        'auth:api', 'ensure.token.tenant.matches', 'ensure.session.current',
    ]);
});
