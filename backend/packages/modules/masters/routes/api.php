<?php

declare(strict_types=1);

use Ibiz\Modules\Masters\Http\Controllers\CashDenominationController;
use Ibiz\Modules\Masters\Http\Controllers\CurrencyController;
use Ibiz\Modules\Masters\Http\Controllers\CurrencySettingController;
use Ibiz\Modules\Masters\Http\Controllers\DocumentNumberSequenceController;
use Ibiz\Modules\Masters\Http\Controllers\DocumentTemplateController;
use Ibiz\Modules\Masters\Http\Controllers\LookupValueController;
use Ibiz\Modules\Masters\Http\Controllers\PaymentMethodController;
use Ibiz\Modules\Masters\Http\Controllers\TaxCategoryController;
use Illuminate\Support\Facades\Route;

// Masters module API — registered by MastersServiceProvider under middleware
//   initialize.tenancy.by.header, auth:api, resolve.tenant.scope, module.enabled:masters
// with prefix api/company/masters, so the full path is e.g.
// api/company/masters/payment-methods. resolve.tenant.scope activates the
// per-company connection, so every CompanyScoped model hits the active
// company database. Permission names mirror PermissionRegistry entities.
// (Voucher types are owned by accounting and stock transaction types by
// inventory — see their module route files.)

$entities = [
    'tax-categories' => [TaxCategoryController::class, 'tax_category'],
    'payment-methods' => [PaymentMethodController::class, 'payment_method'],
    'cash-denominations' => [CashDenominationController::class, 'cash_denomination'],
    'lookup-values' => [LookupValueController::class, 'lookup_value'],
    'document-number-sequences' => [DocumentNumberSequenceController::class, 'document_number_sequence'],
];

foreach ($entities as $uri => [$controller, $permission]) {
    Route::get($uri, [$controller, 'index'])
        ->name("{$uri}.index")
        ->middleware("permission:{$permission}:view");

    Route::get("{$uri}/{id}", [$controller, 'show'])
        ->name("{$uri}.show")
        ->middleware("permission:{$permission}:view");

    Route::post($uri, [$controller, 'store'])
        ->name("{$uri}.store")
        ->middleware("permission:{$permission}:create");

    Route::put("{$uri}/{id}", [$controller, 'update'])
        ->name("{$uri}.update")
        ->middleware("permission:{$permission}:edit");

    Route::delete("{$uri}/{id}", [$controller, 'destroy'])
        ->name("{$uri}.destroy")
        ->middleware("permission:{$permission}:delete");
}

// Document templates — CRUD plus the designer/render endpoints. `placeholders`
// and `preview` are declared before `{id}` so they are not shadowed by show.
Route::get('document-templates', [DocumentTemplateController::class, 'index'])
    ->name('document-templates.index')
    ->middleware('permission:document_template:view');
Route::get('document-templates/placeholders', [DocumentTemplateController::class, 'placeholders'])
    ->name('document-templates.placeholders')
    ->middleware('permission:document_template:view');
Route::post('document-templates/preview', [DocumentTemplateController::class, 'preview'])
    ->name('document-templates.preview')
    ->middleware('permission:document_template:view');
Route::get('document-templates/{id}/render', [DocumentTemplateController::class, 'render'])
    ->name('document-templates.render')
    ->middleware('permission:document_template:view');
Route::get('document-templates/{id}', [DocumentTemplateController::class, 'show'])
    ->name('document-templates.show')
    ->middleware('permission:document_template:view');
Route::post('document-templates', [DocumentTemplateController::class, 'store'])
    ->name('document-templates.store')
    ->middleware('permission:document_template:create');
Route::put('document-templates/{id}', [DocumentTemplateController::class, 'update'])
    ->name('document-templates.update')
    ->middleware('permission:document_template:edit');
Route::delete('document-templates/{id}', [DocumentTemplateController::class, 'destroy'])
    ->name('document-templates.destroy')
    ->middleware('permission:document_template:delete');

// Currencies — the company's currency register, plus the NRB exchange-rate
// feed. `exchange-rates` is declared before `{id}` so it is not shadowed.
Route::get('currencies', [CurrencyController::class, 'index'])
    ->name('currencies.index')
    ->middleware('permission:currency:view');
Route::get('currencies/exchange-rates', [CurrencyController::class, 'exchangeRates'])
    ->name('currencies.exchange-rates')
    ->middleware('permission:currency:view');
Route::post('currencies', [CurrencyController::class, 'store'])
    ->name('currencies.store')
    ->middleware('permission:currency:create');
Route::get('currencies/{id}', [CurrencyController::class, 'show'])
    ->name('currencies.show')
    ->middleware('permission:currency:view');
Route::put('currencies/{id}', [CurrencyController::class, 'update'])
    ->name('currencies.update')
    ->middleware('permission:currency:edit');
Route::post('currencies/{id}/toggle-status', [CurrencyController::class, 'changeStatus'])
    ->name('currencies.toggle-status')
    ->middleware('permission:currency:edit');
Route::delete('currencies/{id}', [CurrencyController::class, 'destroy'])
    ->name('currencies.destroy')
    ->middleware('permission:currency:delete');

// Company currency settings — a singleton row per company database.
Route::get('currency-settings', [CurrencySettingController::class, 'index'])
    ->name('currency-settings.index')
    ->middleware('permission:company_currency_setting:view');
Route::get('currency-settings/current', [CurrencySettingController::class, 'show'])
    ->name('currency-settings.show')
    ->middleware('permission:company_currency_setting:view');
Route::get('currency-settings/cash-breakdown', [CurrencySettingController::class, 'cashBreakdown'])
    ->name('currency-settings.cash-breakdown')
    ->middleware('permission:company_currency_setting:view');
Route::post('currency-settings', [CurrencySettingController::class, 'store'])
    ->name('currency-settings.store')
    ->middleware('permission:company_currency_setting:create');
Route::put('currency-settings/{id}', [CurrencySettingController::class, 'update'])
    ->name('currency-settings.update')
    ->middleware('permission:company_currency_setting:edit');
Route::delete('currency-settings/{id}', [CurrencySettingController::class, 'destroy'])
    ->name('currency-settings.destroy')
    ->middleware('permission:company_currency_setting:delete');
