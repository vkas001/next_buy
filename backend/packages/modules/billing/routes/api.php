<?php

declare(strict_types=1);

// Billing module — company-realm management routes (reference entities).
// Loaded by ModuleServiceProvider::registerRoutes() under:
//   middleware: auth:api, resolve.tenant.scope, module.enabled:billing
//   prefix:     api/company/billing

use Ibiz\Modules\Billing\Http\Controllers\BillSundryTypeController;
use Ibiz\Modules\Billing\Http\Controllers\DiscountRuleController;
use Ibiz\Modules\Billing\Http\Controllers\DiscountStructureController;
use Illuminate\Support\Facades\Route;

// ── Bill sundry types ───────────────────────────────────────────────────────
Route::get('bill-sundry-types', [BillSundryTypeController::class, 'index'])
    ->middleware('permission:bill_sundry_type:view')->name('billing.bill-sundry-types.index');
Route::post('bill-sundry-types', [BillSundryTypeController::class, 'store'])
    ->middleware('permission:bill_sundry_type:create')->name('billing.bill-sundry-types.store');
Route::get('bill-sundry-types/{id}', [BillSundryTypeController::class, 'show'])
    ->middleware('permission:bill_sundry_type:view')->name('billing.bill-sundry-types.show');
Route::put('bill-sundry-types/{id}', [BillSundryTypeController::class, 'update'])
    ->middleware('permission:bill_sundry_type:edit')->name('billing.bill-sundry-types.update');
Route::delete('bill-sundry-types/{id}', [BillSundryTypeController::class, 'destroy'])
    ->middleware('permission:bill_sundry_type:delete')->name('billing.bill-sundry-types.destroy');

// ── Discount structures ─────────────────────────────────────────────────────
Route::get('discount-structures', [DiscountStructureController::class, 'index'])
    ->middleware('permission:discount_structure:view')->name('billing.discount-structures.index');
Route::post('discount-structures', [DiscountStructureController::class, 'store'])
    ->middleware('permission:discount_structure:create')->name('billing.discount-structures.store');
Route::get('discount-structures/{id}', [DiscountStructureController::class, 'show'])
    ->middleware('permission:discount_structure:view')->name('billing.discount-structures.show');
Route::put('discount-structures/{id}', [DiscountStructureController::class, 'update'])
    ->middleware('permission:discount_structure:edit')->name('billing.discount-structures.update');
Route::delete('discount-structures/{id}', [DiscountStructureController::class, 'destroy'])
    ->middleware('permission:discount_structure:delete')->name('billing.discount-structures.destroy');

// ── Discount rules (quantity tiers of a structure) ──────────────────────────
Route::get('discount-rules', [DiscountRuleController::class, 'index'])
    ->middleware('permission:discount_structure:view')->name('billing.discount-rules.index');
Route::post('discount-rules', [DiscountRuleController::class, 'store'])
    ->middleware('permission:discount_structure:create')->name('billing.discount-rules.store');
Route::get('discount-rules/{id}', [DiscountRuleController::class, 'show'])
    ->middleware('permission:discount_structure:view')->name('billing.discount-rules.show');
Route::put('discount-rules/{id}', [DiscountRuleController::class, 'update'])
    ->middleware('permission:discount_structure:edit')->name('billing.discount-rules.update');
Route::delete('discount-rules/{id}', [DiscountRuleController::class, 'destroy'])
    ->middleware('permission:discount_structure:delete')->name('billing.discount-rules.destroy');
