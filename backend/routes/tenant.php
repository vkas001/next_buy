<?php

declare(strict_types=1);

use App\Http\Controllers\Tenant\Company\TaxSettingController;
use Ibiz\Modules\Masters\Http\Controllers\CurrencyController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Here you can register the tenant routes for your application.
| These routes are loaded by the TenantRouteServiceProvider.
|
| Feel free to customize them however you want. Good luck!
|
*/

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {
    Route::get('/', function () {
        return 'This is your multi-tenant application. The id of the current tenant is '.tenant('id');
    });
});

Route::middleware([
    'initialize.tenancy.by.header',
    'api',
    'throttle:tenant-api',
])->prefix('api')->group(function () {
    Route::middleware([
        'auth:api',
        'check.package',
        'impersonation.tenant.match',
        'resolve.tenant.scope',
    ])->group(function () {
        Route::prefix('tenant')->group(function () {
            Route::get('currencies/exchange-rates', [CurrencyController::class, 'exchangeRates'])
                ->middleware('permission:currency:view');
            Route::get('tax-settings', [TaxSettingController::class, 'index']);
            Route::get('tax-settings/{taxSetting}', [TaxSettingController::class, 'show']);
        });
    });
});
