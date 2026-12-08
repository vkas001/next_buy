<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BootstrapContextController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\TwoFactorController;
use Illuminate\Support\Facades\Route;

// Boot context (public, no tenancy): realm resolution for the SPA.
Route::middleware('throttle:api')->get('/bootstrap/context', BootstrapContextController::class);

// Central domain routes (no tenancy middleware)
Route::middleware('throttle:auth')->prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/confirm-session', [AuthController::class, 'confirmSession']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
    Route::post('/2fa/verify', [TwoFactorController::class, 'verify']);
});

// Package routes (public)
Route::middleware('throttle:api')->prefix('packages')->group(function () {
    Route::get('/', [PackageController::class, 'index']);
    Route::get('/compare', [PackageController::class, 'compare']);
    Route::get('/{package}', [PackageController::class, 'show']);
});
