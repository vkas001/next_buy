<?php

declare(strict_types=1);

use Ibiz\Modules\Inventory\Http\Controllers\ItemSerialController;
use Ibiz\Modules\Inventory\Http\Controllers\OpeningStockController;
use Ibiz\Modules\Inventory\Http\Controllers\StockAdjustmentController;
use Ibiz\Modules\Inventory\Http\Controllers\StockBatchController;
use Ibiz\Modules\Inventory\Http\Controllers\StockMasterController;
use Ibiz\Modules\Inventory\Http\Controllers\StockMovementController;
use Ibiz\Modules\Inventory\Http\Controllers\StockReservationController;
use Ibiz\Modules\Inventory\Http\Controllers\StockTransferController;
use Illuminate\Support\Facades\Route;

// Inventory stock API routes. This file is required from the module's main
// routes/api.php so it can be authored independently of the catalog agent's
// routes without risking a merge conflict on the same file.
//
// Every route is gated by an explicit Spatie permission (see
// App\Services\AccessControl\PermissionRegistry "Stock" / "Inventory" groups).

Route::get('stock-masters', [StockMasterController::class, 'index'])
    ->name('stock-masters.index')
    ->middleware('permission:stock_master:view');
Route::get('stock-masters/{stockMaster}', [StockMasterController::class, 'show'])
    ->name('stock-masters.show')
    ->middleware('permission:stock_master:view');

Route::get('stock-movements', [StockMovementController::class, 'index'])
    ->name('stock-movements.index')
    ->middleware('permission:stock_transaction:view');
Route::post('stock-movements', [StockMovementController::class, 'store'])
    ->name('stock-movements.store')
    ->middleware('permission:stock_transaction:create');

Route::get('stock-transfers', [StockTransferController::class, 'index'])
    ->name('stock-transfers.index')
    ->middleware('permission:stock_transfer:view');
Route::get('stock-transfers/{stockTransfer}', [StockTransferController::class, 'show'])
    ->name('stock-transfers.show')
    ->middleware('permission:stock_transfer:view');
Route::post('stock-transfers', [StockTransferController::class, 'store'])
    ->name('stock-transfers.store')
    ->middleware('permission:stock_transfer:create');
Route::post('stock-transfers/{stockTransfer}/post', [StockTransferController::class, 'post'])
    ->name('stock-transfers.post')
    ->middleware('permission:stock_transfer:post');
Route::post('stock-transfers/{stockTransfer}/cancel', [StockTransferController::class, 'cancel'])
    ->name('stock-transfers.cancel')
    ->middleware('permission:stock_transfer:cancel');

Route::get('stock-adjustments', [StockAdjustmentController::class, 'index'])
    ->name('stock-adjustments.index')
    ->middleware('permission:stock_adjustment:view');
Route::post('stock-adjustments', [StockAdjustmentController::class, 'store'])
    ->name('stock-adjustments.store')
    ->middleware('permission:stock_adjustment:create');
Route::get('stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'show'])
    ->name('stock-adjustments.show')
    ->middleware('permission:stock_adjustment:view');
Route::put('stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'update'])
    ->name('stock-adjustments.update')
    ->middleware('permission:stock_adjustment:edit');
Route::delete('stock-adjustments/{stockAdjustment}', [StockAdjustmentController::class, 'destroy'])
    ->name('stock-adjustments.destroy')
    ->middleware('permission:stock_adjustment:delete');
Route::post('stock-adjustments/{stockAdjustment}/approve', [StockAdjustmentController::class, 'approve'])
    ->name('stock-adjustments.approve')
    ->middleware('permission:stock_adjustment:approve');

Route::get('stock/low-stock', [StockMasterController::class, 'lowStock'])
    ->name('stock.low-stock')
    ->middleware('permission:stock_master:view');

Route::get('opening-stocks', [OpeningStockController::class, 'index'])
    ->name('opening-stocks.index')
    ->middleware('permission:opening_stock:view');
Route::post('opening-stocks', [OpeningStockController::class, 'store'])
    ->name('opening-stocks.store')
    ->middleware('permission:opening_stock:create');
Route::get('opening-stocks/{openingStock}', [OpeningStockController::class, 'show'])
    ->name('opening-stocks.show')
    ->middleware('permission:opening_stock:view');
Route::put('opening-stocks/{openingStock}', [OpeningStockController::class, 'update'])
    ->name('opening-stocks.update')
    ->middleware('permission:opening_stock:edit');
Route::delete('opening-stocks/{openingStock}', [OpeningStockController::class, 'destroy'])
    ->name('opening-stocks.destroy')
    ->middleware('permission:opening_stock:delete');

Route::get('stock-batches', [StockBatchController::class, 'index'])
    ->name('stock-batches.index')
    ->middleware('permission:stock_batch:view');
Route::get('stock-batches/{stockBatch}', [StockBatchController::class, 'show'])
    ->name('stock-batches.show')
    ->middleware('permission:stock_batch:view');

Route::get('item-serials', [ItemSerialController::class, 'index'])
    ->name('item-serials.index')
    ->middleware('permission:item_serial:view');
Route::get('item-serials/{id}', [ItemSerialController::class, 'show'])
    ->name('item-serials.show')
    ->middleware('permission:item_serial:view');

Route::get('stock-reservations', [StockReservationController::class, 'index'])
    ->name('stock-reservations.index')
    ->middleware('permission:stock_reservation:view');
Route::get('stock-reservations/{id}', [StockReservationController::class, 'show'])
    ->name('stock-reservations.show')
    ->middleware('permission:stock_reservation:view');
Route::post('stock-reservations/{id}/release', [StockReservationController::class, 'release'])
    ->name('stock-reservations.release')
    ->middleware('permission:stock_reservation:release');
