<?php

// Cafe module routes — registered under module.enabled:cafe middleware. The
// module prefix (api/company/cafe) is applied by ModuleServiceProvider.

use Ibiz\Modules\Cafe\Http\Controllers\CafeKdsController;
use Ibiz\Modules\Cafe\Http\Controllers\CafeMenuCategoryController;
use Ibiz\Modules\Cafe\Http\Controllers\CafeMenuItemController;
use Ibiz\Modules\Cafe\Http\Controllers\CafeModifierController;
use Ibiz\Modules\Cafe\Http\Controllers\CafeModifierGroupController;
use Ibiz\Modules\Cafe\Http\Controllers\CafeOrderController;
use Ibiz\Modules\Cafe\Http\Controllers\CafeRecipeController;
use Ibiz\Modules\Cafe\Http\Controllers\CafeStationController;
use Ibiz\Modules\Cafe\Http\Controllers\CafeTableController;
use Illuminate\Support\Facades\Route;

// --- Tables (catalog) --------------------------------------------------------
Route::prefix('tables')->group(function (): void {
    Route::get('/', [CafeTableController::class, 'index'])->name('cafe-tables.index')->middleware('permission:cafe_table:view');
    Route::post('/', [CafeTableController::class, 'store'])->name('cafe-tables.store')->middleware('permission:cafe_table:create');
    Route::get('/{id}', [CafeTableController::class, 'show'])->whereNumber('id')->name('cafe-tables.show')->middleware('permission:cafe_table:view');
    Route::put('/{id}', [CafeTableController::class, 'update'])->whereNumber('id')->name('cafe-tables.update')->middleware('permission:cafe_table:edit');
    Route::delete('/{id}', [CafeTableController::class, 'destroy'])->whereNumber('id')->name('cafe-tables.destroy')->middleware('permission:cafe_table:delete');
});

// --- Menu (categories, items, modifier groups, modifiers) --------------------
Route::prefix('menu')->group(function (): void {
    Route::prefix('categories')->group(function (): void {
        Route::get('/', [CafeMenuCategoryController::class, 'index'])->name('cafe-menu-categories.index')->middleware('permission:cafe_menu:view');
        Route::post('/', [CafeMenuCategoryController::class, 'store'])->name('cafe-menu-categories.store')->middleware('permission:cafe_menu:manage');
        Route::get('/{id}', [CafeMenuCategoryController::class, 'show'])->whereNumber('id')->name('cafe-menu-categories.show')->middleware('permission:cafe_menu:view');
        Route::put('/{id}', [CafeMenuCategoryController::class, 'update'])->whereNumber('id')->name('cafe-menu-categories.update')->middleware('permission:cafe_menu:manage');
        Route::delete('/{id}', [CafeMenuCategoryController::class, 'destroy'])->whereNumber('id')->name('cafe-menu-categories.destroy')->middleware('permission:cafe_menu:manage');
    });

    Route::prefix('items')->group(function (): void {
        Route::get('/', [CafeMenuItemController::class, 'index'])->name('cafe-menu-items.index')->middleware('permission:cafe_menu:view');
        Route::post('/', [CafeMenuItemController::class, 'store'])->name('cafe-menu-items.store')->middleware('permission:cafe_menu:manage');
        Route::get('/{id}', [CafeMenuItemController::class, 'show'])->whereNumber('id')->name('cafe-menu-items.show')->middleware('permission:cafe_menu:view');
        Route::put('/{id}', [CafeMenuItemController::class, 'update'])->whereNumber('id')->name('cafe-menu-items.update')->middleware('permission:cafe_menu:manage');
        Route::delete('/{id}', [CafeMenuItemController::class, 'destroy'])->whereNumber('id')->name('cafe-menu-items.destroy')->middleware('permission:cafe_menu:manage');
        Route::post('/{id}/modifier-groups', [CafeMenuItemController::class, 'syncModifierGroups'])->whereNumber('id')->name('cafe-menu-items.modifier-groups')->middleware('permission:cafe_menu:manage');
    });

    Route::prefix('modifier-groups')->group(function (): void {
        Route::get('/', [CafeModifierGroupController::class, 'index'])->name('cafe-modifier-groups.index')->middleware('permission:cafe_menu:view');
        Route::post('/', [CafeModifierGroupController::class, 'store'])->name('cafe-modifier-groups.store')->middleware('permission:cafe_menu:manage');
        Route::get('/{id}', [CafeModifierGroupController::class, 'show'])->whereNumber('id')->name('cafe-modifier-groups.show')->middleware('permission:cafe_menu:view');
        Route::put('/{id}', [CafeModifierGroupController::class, 'update'])->whereNumber('id')->name('cafe-modifier-groups.update')->middleware('permission:cafe_menu:manage');
        Route::delete('/{id}', [CafeModifierGroupController::class, 'destroy'])->whereNumber('id')->name('cafe-modifier-groups.destroy')->middleware('permission:cafe_menu:manage');
    });

    Route::prefix('modifiers')->group(function (): void {
        Route::get('/', [CafeModifierController::class, 'index'])->name('cafe-modifiers.index')->middleware('permission:cafe_menu:view');
        Route::post('/', [CafeModifierController::class, 'store'])->name('cafe-modifiers.store')->middleware('permission:cafe_menu:manage');
        Route::get('/{id}', [CafeModifierController::class, 'show'])->whereNumber('id')->name('cafe-modifiers.show')->middleware('permission:cafe_menu:view');
        Route::put('/{id}', [CafeModifierController::class, 'update'])->whereNumber('id')->name('cafe-modifiers.update')->middleware('permission:cafe_menu:manage');
        Route::delete('/{id}', [CafeModifierController::class, 'destroy'])->whereNumber('id')->name('cafe-modifiers.destroy')->middleware('permission:cafe_menu:manage');
    });
});

// --- Stations (KDS routing) --------------------------------------------------
Route::prefix('stations')->group(function (): void {
    Route::get('/', [CafeStationController::class, 'index'])->name('cafe-stations.index')->middleware('permission:cafe_station:view');
    Route::post('/', [CafeStationController::class, 'store'])->name('cafe-stations.store')->middleware('permission:cafe_station:manage');
    Route::get('/{id}', [CafeStationController::class, 'show'])->whereNumber('id')->name('cafe-stations.show')->middleware('permission:cafe_station:view');
    Route::put('/{id}', [CafeStationController::class, 'update'])->whereNumber('id')->name('cafe-stations.update')->middleware('permission:cafe_station:manage');
    Route::delete('/{id}', [CafeStationController::class, 'destroy'])->whereNumber('id')->name('cafe-stations.destroy')->middleware('permission:cafe_station:manage');
});

// --- Recipes (ingredient depletion) ------------------------------------------
Route::prefix('recipes')->group(function (): void {
    Route::get('/', [CafeRecipeController::class, 'index'])->name('cafe-recipes.index')->middleware('permission:cafe_recipe:view');
    Route::post('/', [CafeRecipeController::class, 'store'])->name('cafe-recipes.store')->middleware('permission:cafe_recipe:manage');
    Route::get('/{id}', [CafeRecipeController::class, 'show'])->whereNumber('id')->name('cafe-recipes.show')->middleware('permission:cafe_recipe:view');
    Route::put('/{id}', [CafeRecipeController::class, 'update'])->whereNumber('id')->name('cafe-recipes.update')->middleware('permission:cafe_recipe:manage');
    Route::delete('/{id}', [CafeRecipeController::class, 'destroy'])->whereNumber('id')->name('cafe-recipes.destroy')->middleware('permission:cafe_recipe:manage');
});

// --- KDS / BDS (kitchen & barista display) -----------------------------------
Route::prefix('kds')->group(function (): void {
    Route::get('/tickets', [CafeKdsController::class, 'tickets'])->name('cafe-kds.tickets')->middleware('permission:cafe_kds:view');
    Route::post('/tickets/{id}/status', [CafeKdsController::class, 'advance'])->whereNumber('id')->name('cafe-kds.tickets.advance')->middleware('permission:cafe_kds:manage');
});

// --- Orders (lifecycle) ------------------------------------------------------
Route::prefix('orders')->group(function (): void {
    Route::get('/', [CafeOrderController::class, 'index'])->name('cafe-orders.index')->middleware('permission:cafe_order:view');
    Route::post('/', [CafeOrderController::class, 'store'])->name('cafe-orders.store')->middleware('permission:cafe_order:create');
    Route::get('/{id}', [CafeOrderController::class, 'show'])->whereNumber('id')->name('cafe-orders.show')->middleware('permission:cafe_order:view');
    Route::put('/{id}', [CafeOrderController::class, 'update'])->whereNumber('id')->name('cafe-orders.update')->middleware('permission:cafe_order:edit');
    Route::delete('/{id}', [CafeOrderController::class, 'destroy'])->whereNumber('id')->name('cafe-orders.destroy')->middleware('permission:cafe_order:delete');
    Route::post('/{id}/lines', [CafeOrderController::class, 'addLine'])->whereNumber('id')->name('cafe-orders.lines.store')->middleware('permission:cafe_order_line:create');
    Route::delete('/{id}/lines/{lineId}', [CafeOrderController::class, 'removeLine'])->whereNumber('id')->whereNumber('lineId')->name('cafe-orders.lines.destroy')->middleware('permission:cafe_order_line:delete');
    Route::post('/{id}/complete', [CafeOrderController::class, 'complete'])->whereNumber('id')->name('cafe-orders.complete')->middleware('permission:cafe_order:complete');
});
