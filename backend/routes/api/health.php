<?php

use Illuminate\Support\Facades\Route;

// Health endpoints (no auth, no tenancy)
Route::prefix('health')->group(function () {
    Route::get('/', fn () => response()->json(['status' => 'ok']));
    Route::get('/ready', fn () => response()->json(['status' => 'ready']));
});
