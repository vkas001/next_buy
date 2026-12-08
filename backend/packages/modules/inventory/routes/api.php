<?php

use Ibiz\Modules\Inventory\Http\Controllers\BrandController;
use Ibiz\Modules\Inventory\Http\Controllers\ItemController;
use Ibiz\Modules\Inventory\Http\Controllers\ItemGroupController;
use Ibiz\Modules\Inventory\Http\Controllers\ItemPriceController;
use Ibiz\Modules\Inventory\Http\Controllers\ItemTypeController;
use Ibiz\Modules\Inventory\Http\Controllers\ItemUnitController;
use Ibiz\Modules\Inventory\Http\Controllers\ItemVariantController;
use Ibiz\Modules\Inventory\Http\Controllers\MediaController;
use Ibiz\Modules\Inventory\Http\Controllers\PriceListController;
use Ibiz\Modules\Inventory\Http\Controllers\PriceTierController;
use Ibiz\Modules\Inventory\Http\Controllers\TransactionTypeController;
use Illuminate\Support\Facades\Route;

// Inventory module catalog routes.
// Registered by InventoryServiceProvider under middleware:
//   initialize.tenancy.by.header, auth:api, resolve.tenant.scope, module.enabled:inventory
// with prefix api/company/inventory — so the full path is e.g.
// api/company/inventory/items. The resolve.tenant.scope middleware activates the
// per-company database connection, so every CompanyScoped model below queries the
// correct company database automatically.

Route::apiResource('items', ItemController::class);
Route::apiResource('item-groups', ItemGroupController::class);
Route::apiResource('brands', BrandController::class);
Route::apiResource('item-units', ItemUnitController::class);
Route::apiResource('item-types', ItemTypeController::class);

// Price catalog.
Route::apiResource('price-tiers', PriceTierController::class);
Route::apiResource('price-lists', PriceListController::class);
Route::apiResource('item-prices', ItemPriceController::class);

// Entity images (Spatie media). Upload to a named collection and delete by
// media id; the media row is written on the owning model's company connection.
$mediaOwnerTypes = ['items', 'item-variants', 'brands', 'item-groups', 'item-types'];

Route::post('{type}/{id}/media', [MediaController::class, 'store'])
    ->whereIn('type', $mediaOwnerTypes)
    ->name('media.store');
Route::delete('{type}/{id}/media/{media}', [MediaController::class, 'destroy'])
    ->whereIn('type', $mediaOwnerTypes)
    ->name('media.destroy');

// Item variants (per-item sellable variations, e.g. Size x Color).
Route::get('item-variants', [ItemVariantController::class, 'index'])
    ->name('item-variants.index')
    ->middleware('permission:item_variant:view');
Route::get('item-variants/{id}', [ItemVariantController::class, 'show'])
    ->name('item-variants.show')
    ->middleware('permission:item_variant:view');
Route::post('item-variants', [ItemVariantController::class, 'store'])
    ->name('item-variants.store')
    ->middleware('permission:item_variant:create');
Route::put('item-variants/{id}', [ItemVariantController::class, 'update'])
    ->name('item-variants.update')
    ->middleware('permission:item_variant:edit');
Route::delete('item-variants/{id}', [ItemVariantController::class, 'destroy'])
    ->name('item-variants.destroy')
    ->middleware('permission:item_variant:delete');

// Stock transaction-type vocabulary (owned by inventory). Explicit permission
// gates mirror the other reference-data modules; canonical seeded codes are
// protected against rename/delete by the controller.
Route::get('transaction-types', [TransactionTypeController::class, 'index'])
    ->name('transaction-types.index')
    ->middleware('permission:transaction_type:view');
Route::get('transaction-types/{id}', [TransactionTypeController::class, 'show'])
    ->name('transaction-types.show')
    ->middleware('permission:transaction_type:view');
Route::post('transaction-types', [TransactionTypeController::class, 'store'])
    ->name('transaction-types.store')
    ->middleware('permission:transaction_type:create');
Route::put('transaction-types/{id}', [TransactionTypeController::class, 'update'])
    ->name('transaction-types.update')
    ->middleware('permission:transaction_type:edit');
Route::delete('transaction-types/{id}', [TransactionTypeController::class, 'destroy'])
    ->name('transaction-types.destroy')
    ->middleware('permission:transaction_type:delete');

// Inventory stock API (StockMaster, StockMovement, StockAdjustment, reports).
// Authored in a separate file so it can be maintained independently of the
// catalog routes without colliding on this shared file.
require __DIR__.'/api_stock.php';
