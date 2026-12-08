<?php

// Bar module routes — registered under module.enabled:bar middleware. The
// module prefix (api/company/bar) is applied by ModuleServiceProvider.

use Ibiz\Modules\Bar\Http\Controllers\BarOrderController;
use Ibiz\Modules\Bar\Http\Controllers\BarTabController;
use Ibiz\Modules\Bar\Http\Controllers\BarTableController;
use Illuminate\Support\Facades\Route;

// --- Tables (catalog) --------------------------------------------------------
Route::prefix('tables')->group(function (): void {
    Route::get('/', [BarTableController::class, 'index'])->name('bar-tables.index')->middleware('permission:bar_table:view');
    Route::post('/', [BarTableController::class, 'store'])->name('bar-tables.store')->middleware('permission:bar_table:create');
    Route::get('/{id}', [BarTableController::class, 'show'])->whereNumber('id')->name('bar-tables.show')->middleware('permission:bar_table:view');
    Route::put('/{id}', [BarTableController::class, 'update'])->whereNumber('id')->name('bar-tables.update')->middleware('permission:bar_table:edit');
    Route::delete('/{id}', [BarTableController::class, 'destroy'])->whereNumber('id')->name('bar-tables.destroy')->middleware('permission:bar_table:delete');
});

// --- Tabs (lifecycle) --------------------------------------------------------
Route::prefix('tabs')->group(function (): void {
    Route::get('/', [BarTabController::class, 'index'])->name('bar-tabs.index')->middleware('permission:bar_tab:view');
    Route::post('/', [BarTabController::class, 'store'])->name('bar-tabs.store')->middleware('permission:bar_tab:create');
    Route::get('/{id}', [BarTabController::class, 'show'])->whereNumber('id')->name('bar-tabs.show')->middleware('permission:bar_tab:view');
    Route::put('/{id}', [BarTabController::class, 'update'])->whereNumber('id')->name('bar-tabs.update')->middleware('permission:bar_tab:edit');
    Route::delete('/{id}', [BarTabController::class, 'destroy'])->whereNumber('id')->name('bar-tabs.destroy')->middleware('permission:bar_tab:delete');
    Route::post('/{id}/close', [BarTabController::class, 'close'])->whereNumber('id')->name('bar-tabs.close')->middleware('permission:bar_tab:close');
});

// --- Orders (lifecycle) ------------------------------------------------------
Route::prefix('orders')->group(function (): void {
    Route::get('/', [BarOrderController::class, 'index'])->name('bar-orders.index')->middleware('permission:bar_order:view');
    Route::post('/', [BarOrderController::class, 'store'])->name('bar-orders.store')->middleware('permission:bar_order:create');
    Route::get('/{id}', [BarOrderController::class, 'show'])->whereNumber('id')->name('bar-orders.show')->middleware('permission:bar_order:view');
    Route::put('/{id}', [BarOrderController::class, 'update'])->whereNumber('id')->name('bar-orders.update')->middleware('permission:bar_order:edit');
    Route::delete('/{id}', [BarOrderController::class, 'destroy'])->whereNumber('id')->name('bar-orders.destroy')->middleware('permission:bar_order:delete');
    Route::post('/{id}/lines', [BarOrderController::class, 'addLine'])->whereNumber('id')->name('bar-orders.lines.store')->middleware('permission:bar_order_line:create');
    Route::delete('/{id}/lines/{lineId}', [BarOrderController::class, 'removeLine'])->whereNumber('id')->whereNumber('lineId')->name('bar-orders.lines.destroy')->middleware('permission:bar_order_line:delete');
    Route::post('/{id}/complete', [BarOrderController::class, 'complete'])->whereNumber('id')->name('bar-orders.complete')->middleware('permission:bar_order:complete');
});
