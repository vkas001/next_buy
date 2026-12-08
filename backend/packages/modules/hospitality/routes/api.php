<?php

// Hospitality module routes — registered under module.enabled:hospitality
// middleware. The module prefix (api/company/hospitality) is applied by
// ModuleServiceProvider.

use Ibiz\Modules\Hospitality\Http\Controllers\HotelFolioController;
use Ibiz\Modules\Hospitality\Http\Controllers\HotelRatePlanController;
use Ibiz\Modules\Hospitality\Http\Controllers\HotelRoomController;
use Ibiz\Modules\Hospitality\Http\Controllers\HotelRoomTypeController;
use Illuminate\Support\Facades\Route;

// --- Folios (front office) --------------------------------------------------
Route::get('/', [HotelFolioController::class, 'index'])
    ->name('hospitality.folios.index')
    ->middleware('permission:hotel_folio:view');
Route::post('/', [HotelFolioController::class, 'store'])
    ->name('hospitality.folios.store')
    ->middleware('permission:hotel_folio:create');
Route::get('/{id}', [HotelFolioController::class, 'show'])
    ->whereNumber('id')
    ->name('hospitality.folios.show')
    ->middleware('permission:hotel_folio:view');
Route::post('/{id}/lines', [HotelFolioController::class, 'addLine'])
    ->whereNumber('id')
    ->name('hospitality.folios.lines.store')
    ->middleware('permission:hotel_folio:add_line');
Route::post('/{id}/close', [HotelFolioController::class, 'close'])
    ->whereNumber('id')
    ->name('hospitality.folios.close')
    ->middleware('permission:hotel_folio:close');
Route::post('/{id}/post-invoice', [HotelFolioController::class, 'postToInvoice'])
    ->whereNumber('id')
    ->name('hospitality.folios.post-invoice')
    ->middleware('permission:hotel_folio:post_invoice');

// --- Catalogs ---------------------------------------------------------------
Route::prefix('room-types')->group(function (): void {
    Route::get('/', [HotelRoomTypeController::class, 'index'])->name('hospitality.room-types.index')->middleware('permission:hotel_room_type:view');
    Route::post('/', [HotelRoomTypeController::class, 'store'])->name('hospitality.room-types.store')->middleware('permission:hotel_room_type:create');
    Route::get('/{id}', [HotelRoomTypeController::class, 'show'])->name('hospitality.room-types.show')->middleware('permission:hotel_room_type:view');
    Route::put('/{id}', [HotelRoomTypeController::class, 'update'])->name('hospitality.room-types.update')->middleware('permission:hotel_room_type:edit');
    Route::delete('/{id}', [HotelRoomTypeController::class, 'destroy'])->name('hospitality.room-types.destroy')->middleware('permission:hotel_room_type:delete');
});

Route::prefix('rooms')->group(function (): void {
    Route::get('/', [HotelRoomController::class, 'index'])->name('hospitality.rooms.index')->middleware('permission:hotel_room:view');
    Route::post('/', [HotelRoomController::class, 'store'])->name('hospitality.rooms.store')->middleware('permission:hotel_room:create');
    Route::get('/{id}', [HotelRoomController::class, 'show'])->name('hospitality.rooms.show')->middleware('permission:hotel_room:view');
    Route::put('/{id}', [HotelRoomController::class, 'update'])->name('hospitality.rooms.update')->middleware('permission:hotel_room:edit');
    Route::delete('/{id}', [HotelRoomController::class, 'destroy'])->name('hospitality.rooms.destroy')->middleware('permission:hotel_room:delete');
});

Route::prefix('rate-plans')->group(function (): void {
    Route::get('/', [HotelRatePlanController::class, 'index'])->name('hospitality.rate-plans.index')->middleware('permission:hotel_rate_plan:view');
    Route::post('/', [HotelRatePlanController::class, 'store'])->name('hospitality.rate-plans.store')->middleware('permission:hotel_rate_plan:create');
    Route::get('/{id}', [HotelRatePlanController::class, 'show'])->name('hospitality.rate-plans.show')->middleware('permission:hotel_rate_plan:view');
    Route::put('/{id}', [HotelRatePlanController::class, 'update'])->name('hospitality.rate-plans.update')->middleware('permission:hotel_rate_plan:edit');
    Route::delete('/{id}', [HotelRatePlanController::class, 'destroy'])->name('hospitality.rate-plans.destroy')->middleware('permission:hotel_rate_plan:delete');
});
