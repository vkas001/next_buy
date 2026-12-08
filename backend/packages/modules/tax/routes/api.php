<?php

declare(strict_types=1);

use Ibiz\Modules\Tax\Http\Controllers\LocalTaxController;
use Ibiz\Modules\Tax\Http\Controllers\TaxRateChangeController;
use Ibiz\Modules\Tax\Http\Controllers\TaxReturnPeriodController;
use Illuminate\Support\Facades\Route;

// Tax module API — registered by TaxServiceProvider::registerRoutes() under
// middleware throttle:tenant-api, initialize.tenancy.by.header, auth:api,
// ensure.token.tenant.matches, resolve.tenant.scope, module.enabled:tax with
// prefix api/company/tax, so the full path is e.g.
// api/company/tax/tax-rate-changes. resolve.tenant.scope activates the
// per-company connection, so every CompanyScoped model hits the active company
// database. Permission names mirror PermissionRegistry entities.
//
// tax_rate_change grants create/view only (rate changes are append-only
// history rows), so it exposes index/show/store and no update/destroy.

Route::get('tax-rate-changes', [TaxRateChangeController::class, 'index'])
    ->name('tax-rate-changes.index')
    ->middleware('permission:tax_rate_change:view');

Route::get('tax-rate-changes/{id}', [TaxRateChangeController::class, 'show'])
    ->name('tax-rate-changes.show')
    ->middleware('permission:tax_rate_change:view');

Route::post('tax-rate-changes', [TaxRateChangeController::class, 'store'])
    ->name('tax-rate-changes.store')
    ->middleware('permission:tax_rate_change:create');

Route::get('local-taxes', [LocalTaxController::class, 'index'])
    ->name('local-taxes.index')
    ->middleware('permission:local_tax:view');

Route::get('local-taxes/{id}', [LocalTaxController::class, 'show'])
    ->name('local-taxes.show')
    ->middleware('permission:local_tax:view');

Route::post('local-taxes', [LocalTaxController::class, 'store'])
    ->name('local-taxes.store')
    ->middleware('permission:local_tax:create');

Route::put('local-taxes/{id}', [LocalTaxController::class, 'update'])
    ->name('local-taxes.update')
    ->middleware('permission:local_tax:edit');

Route::delete('local-taxes/{id}', [LocalTaxController::class, 'destroy'])
    ->name('local-taxes.destroy')
    ->middleware('permission:local_tax:delete');

Route::get('tax-return-periods', [TaxReturnPeriodController::class, 'index'])
    ->name('tax-return-periods.index')
    ->middleware('permission:tax_return_period:view');

Route::get('tax-return-periods/{id}', [TaxReturnPeriodController::class, 'show'])
    ->name('tax-return-periods.show')
    ->middleware('permission:tax_return_period:view');

Route::post('tax-return-periods', [TaxReturnPeriodController::class, 'store'])
    ->name('tax-return-periods.store')
    ->middleware('permission:tax_return_period:create');

Route::put('tax-return-periods/{id}', [TaxReturnPeriodController::class, 'update'])
    ->name('tax-return-periods.update')
    ->middleware('permission:tax_return_period:edit');

Route::delete('tax-return-periods/{id}', [TaxReturnPeriodController::class, 'destroy'])
    ->name('tax-return-periods.destroy')
    ->middleware('permission:tax_return_period:delete');
