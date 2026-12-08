<?php

// Gift-cards module routes — registered under module.enabled:gift-cards
// middleware. The module prefix (api/company/gift-cards) is applied by
// ModuleServiceProvider.

use Ibiz\Modules\GiftCards\Http\Controllers\GiftCardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [GiftCardController::class, 'index'])
    ->name('gc-cards.index')
    ->middleware('permission:gc_card:view');
Route::post('/', [GiftCardController::class, 'store'])
    ->name('gc-cards.store')
    ->middleware('permission:gc_card:create');
Route::get('/{id}', [GiftCardController::class, 'show'])
    ->whereNumber('id')
    ->name('gc-cards.show')
    ->middleware('permission:gc_card:view');
Route::get('/{id}/transactions', [GiftCardController::class, 'transactions'])
    ->whereNumber('id')
    ->name('gc-cards.transactions')
    ->middleware('permission:gc_card:view');
Route::post('/{id}/reload', [GiftCardController::class, 'reload'])
    ->whereNumber('id')
    ->name('gc-cards.reload')
    ->middleware('permission:gc_card:reload');
Route::post('/{id}/redeem', [GiftCardController::class, 'redeem'])
    ->whereNumber('id')
    ->name('gc-cards.redeem')
    ->middleware('permission:gc_card:redeem');
Route::post('/{id}/expire', [GiftCardController::class, 'expire'])
    ->whereNumber('id')
    ->name('gc-cards.expire')
    ->middleware('permission:gc_card:expire');
