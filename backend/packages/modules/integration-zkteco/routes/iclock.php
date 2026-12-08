<?php

declare(strict_types=1);

// ZKTeco PUSH (iclock) device endpoints. Registered by
// IntegrationZktecoServiceProvider under the `iclock` prefix with host-bound
// company resolution + ZKTeco device auth — never the authenticated module
// stack (a device has no Passport token or X-Tenant header; plan §3.3/§6.4).

use Ibiz\Modules\IntegrationZkteco\Http\Controllers\ZktecoIclockController;
use Illuminate\Support\Facades\Route;

Route::get('cdata', [ZktecoIclockController::class, 'cdataGet'])->name('integrations.zkteco.cdata.get');
Route::post('cdata', [ZktecoIclockController::class, 'cdataPost'])->name('integrations.zkteco.cdata.post');
Route::get('getrequest', [ZktecoIclockController::class, 'getRequest'])->name('integrations.zkteco.getrequest');
Route::post('devicecmd', [ZktecoIclockController::class, 'deviceCmd'])->name('integrations.zkteco.devicecmd');
Route::match(['get', 'post'], 'ping', [ZktecoIclockController::class, 'ping'])->name('integrations.zkteco.ping');
Route::post('exchange', [ZktecoIclockController::class, 'exchange'])->name('integrations.zkteco.exchange');
Route::match(['get', 'post'], 'edata', [ZktecoIclockController::class, 'edata'])->name('integrations.zkteco.edata');
Route::match(['get', 'post'], 'fdata', [ZktecoIclockController::class, 'edata'])->name('integrations.zkteco.fdata');
Route::get('file', [ZktecoIclockController::class, 'file'])->name('integrations.zkteco.file');
