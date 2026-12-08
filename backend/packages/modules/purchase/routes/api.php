<?php

use Ibiz\Modules\Purchase\Http\Controllers\GoodReceiptNoteController;
use Ibiz\Modules\Purchase\Http\Controllers\PurchaseBillController;
use Ibiz\Modules\Purchase\Http\Controllers\PurchaseOrderController;
use Ibiz\Modules\Purchase\Http\Controllers\PurchaseProposalController;
use Ibiz\Modules\Purchase\Http\Controllers\PurchaseReturnController;
use Ibiz\Modules\Purchase\Http\Controllers\PurchaseTypeController;
use Ibiz\Modules\Purchase\Http\Controllers\SupplierPaymentController;
use Ibiz\Modules\Purchase\Http\Controllers\VendorPerformanceController;
use Illuminate\Support\Facades\Route;

// Purchase module routes.
// Registered by PurchaseServiceProvider under middleware:
//   throttle:tenant-api, initialize.tenancy.by.header, auth:api,
//   ensure.token.tenant.matches, resolve.tenant.scope, module.enabled:purchase
// with prefix api/company/purchase — so the full path is e.g.
// api/company/purchase/purchase-orders. The resolve.tenant.scope middleware
// activates the per-company database connection, so every company-scoped
// purchase model queries the correct company database automatically.

// Purchase types (reference data).
Route::get('purchase-types', [PurchaseTypeController::class, 'index'])
    ->middleware('permission:purchase_type:view')->name('purchase-types.index');
Route::get('purchase-types/{id}', [PurchaseTypeController::class, 'show'])
    ->middleware('permission:purchase_type:view')->name('purchase-types.show');
Route::post('purchase-types', [PurchaseTypeController::class, 'store'])
    ->middleware('permission:purchase_type:create')->name('purchase-types.store');
Route::put('purchase-types/{id}', [PurchaseTypeController::class, 'update'])
    ->middleware('permission:purchase_type:edit')->name('purchase-types.update');
Route::delete('purchase-types/{id}', [PurchaseTypeController::class, 'destroy'])
    ->middleware('permission:purchase_type:delete')->name('purchase-types.destroy');

// Purchase orders.
Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])
    ->middleware('permission:purchase_order:view')->name('purchase-orders.index');
Route::get('purchase-orders/{id}', [PurchaseOrderController::class, 'show'])
    ->middleware('permission:purchase_order:view')->name('purchase-orders.show');
Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])
    ->middleware('permission:purchase_order:create')->name('purchase-orders.store');
Route::put('purchase-orders/{id}', [PurchaseOrderController::class, 'update'])
    ->middleware('permission:purchase_order:edit')->name('purchase-orders.update');
Route::delete('purchase-orders/{id}', [PurchaseOrderController::class, 'destroy'])
    ->middleware('permission:purchase_order:delete')->name('purchase-orders.destroy');
Route::post('purchase-orders/{id}/submit', [PurchaseOrderController::class, 'submit'])
    ->middleware('permission:purchase_order:submit')->name('purchase-orders.submit');
Route::post('purchase-orders/{id}/approve', [PurchaseOrderController::class, 'approve'])
    ->middleware('permission:purchase_order:approve')->name('purchase-orders.approve');
Route::post('purchase-orders/{id}/reject', [PurchaseOrderController::class, 'reject'])
    ->middleware('permission:purchase_order:approve')->name('purchase-orders.reject');
Route::post('purchase-orders/{id}/cancel', [PurchaseOrderController::class, 'cancel'])
    ->middleware('permission:purchase_order:cancel')->name('purchase-orders.cancel');
Route::get('purchase-orders/{id}/receivable-lines', [PurchaseOrderController::class, 'receivableLines'])
    ->middleware('permission:purchase_order:view')->name('purchase-orders.receivable-lines');
Route::get('purchase-orders/{id}/returnable-lines', [PurchaseOrderController::class, 'returnableLines'])
    ->middleware('permission:purchase_order:view')->name('purchase-orders.returnable-lines');

// Good receipt notes (GRN).
Route::get('good-receipt-notes', [GoodReceiptNoteController::class, 'index'])
    ->middleware('permission:good_receipt_note:view')->name('good-receipt-notes.index');
Route::get('good-receipt-notes/{id}', [GoodReceiptNoteController::class, 'show'])
    ->middleware('permission:good_receipt_note:view')->name('good-receipt-notes.show');
Route::post('good-receipt-notes', [GoodReceiptNoteController::class, 'store'])
    ->middleware('permission:good_receipt_note:create')->name('good-receipt-notes.store');
Route::put('good-receipt-notes/{id}', [GoodReceiptNoteController::class, 'update'])
    ->middleware('permission:good_receipt_note:edit')->name('good-receipt-notes.update');
Route::delete('good-receipt-notes/{id}', [GoodReceiptNoteController::class, 'destroy'])
    ->middleware('permission:good_receipt_note:delete')->name('good-receipt-notes.destroy');
Route::post('good-receipt-notes/{id}/confirm', [GoodReceiptNoteController::class, 'confirm'])
    ->middleware('permission:good_receipt_note:confirm')->name('good-receipt-notes.confirm');
Route::post('good-receipt-notes/{id}/cancel', [GoodReceiptNoteController::class, 'cancel'])
    ->middleware('permission:good_receipt_note:cancel')->name('good-receipt-notes.cancel');

// Purchase bills.
Route::get('purchase-bills', [PurchaseBillController::class, 'index'])
    ->middleware('permission:purchase_bill:view')->name('purchase-bills.index');
Route::get('purchase-bills/{id}', [PurchaseBillController::class, 'show'])
    ->middleware('permission:purchase_bill:view')->name('purchase-bills.show');
Route::post('purchase-bills', [PurchaseBillController::class, 'store'])
    ->middleware('permission:purchase_bill:create')->name('purchase-bills.store');
Route::put('purchase-bills/{id}', [PurchaseBillController::class, 'update'])
    ->middleware('permission:purchase_bill:edit')->name('purchase-bills.update');
Route::delete('purchase-bills/{id}', [PurchaseBillController::class, 'destroy'])
    ->middleware('permission:purchase_bill:delete')->name('purchase-bills.destroy');
Route::get('purchase-bills/{id}/preview', [PurchaseBillController::class, 'preview'])
    ->middleware('permission:purchase_bill:view')->name('purchase-bills.preview');
Route::post('purchase-bills/{id}/post', [PurchaseBillController::class, 'post'])
    ->middleware('permission:purchase_bill:post')->name('purchase-bills.post');
Route::post('purchase-bills/{id}/cancel', [PurchaseBillController::class, 'cancel'])
    ->middleware('permission:purchase_bill:cancel')->name('purchase-bills.cancel');
Route::get('purchase-bills/{id}/returnable-lines', [PurchaseBillController::class, 'returnableLines'])
    ->middleware('permission:purchase_bill:view')->name('purchase-bills.returnable-lines');

// Supplier payments.
Route::get('supplier-payments', [SupplierPaymentController::class, 'index'])
    ->middleware('permission:supplier_payment:view')->name('supplier-payments.index');
Route::get('supplier-payments/{id}', [SupplierPaymentController::class, 'show'])
    ->middleware('permission:supplier_payment:view')->name('supplier-payments.show');
Route::post('supplier-payments', [SupplierPaymentController::class, 'store'])
    ->middleware('permission:supplier_payment:create')->name('supplier-payments.store');
Route::put('supplier-payments/{id}', [SupplierPaymentController::class, 'update'])
    ->middleware('permission:supplier_payment:edit')->name('supplier-payments.update');
Route::delete('supplier-payments/{id}', [SupplierPaymentController::class, 'destroy'])
    ->middleware('permission:supplier_payment:delete')->name('supplier-payments.destroy');
Route::post('supplier-payments/{id}/post', [SupplierPaymentController::class, 'post'])
    ->middleware('permission:supplier_payment:post')->name('supplier-payments.post');
Route::post('supplier-payments/{id}/cancel', [SupplierPaymentController::class, 'cancel'])
    ->middleware('permission:supplier_payment:cancel')->name('supplier-payments.cancel');

// Purchase returns / debit notes.
Route::get('purchase-returns', [PurchaseReturnController::class, 'index'])
    ->middleware('permission:purchase_return:view')->name('purchase-returns.index');
Route::get('purchase-returns/{id}', [PurchaseReturnController::class, 'show'])
    ->middleware('permission:purchase_return:view')->name('purchase-returns.show');
Route::post('purchase-returns', [PurchaseReturnController::class, 'store'])
    ->middleware('permission:purchase_return:create')->name('purchase-returns.store');
Route::put('purchase-returns/{id}', [PurchaseReturnController::class, 'update'])
    ->middleware('permission:purchase_return:edit')->name('purchase-returns.update');
Route::delete('purchase-returns/{id}', [PurchaseReturnController::class, 'destroy'])
    ->middleware('permission:purchase_return:delete')->name('purchase-returns.destroy');
Route::post('purchase-returns/{id}/post', [PurchaseReturnController::class, 'post'])
    ->middleware('permission:purchase_return:post')->name('purchase-returns.post');
Route::post('purchase-returns/{id}/cancel', [PurchaseReturnController::class, 'cancel'])
    ->middleware('permission:purchase_return:cancel')->name('purchase-returns.cancel');
Route::post('purchase-returns/{id}/reverse', [PurchaseReturnController::class, 'reverse'])
    ->middleware('permission:purchase_return:reverse')->name('purchase-returns.reverse');

// Auto-reorder proposals (from item reorder / min-max levels).
Route::get('purchase-proposals', [PurchaseProposalController::class, 'index'])
    ->middleware('permission:purchase_proposal:view')->name('purchase-proposals.index');
Route::get('purchase-proposals/{id}', [PurchaseProposalController::class, 'show'])
    ->middleware('permission:purchase_proposal:view')->name('purchase-proposals.show');
Route::post('purchase-proposals/generate', [PurchaseProposalController::class, 'generate'])
    ->middleware('permission:purchase_proposal:generate')->name('purchase-proposals.generate');
Route::post('purchase-proposals/{id}/convert', [PurchaseProposalController::class, 'convert'])
    ->middleware('permission:purchase_proposal:convert')->name('purchase-proposals.convert');
Route::post('purchase-proposals/{id}/dismiss', [PurchaseProposalController::class, 'dismiss'])
    ->middleware('permission:purchase_proposal:convert')->name('purchase-proposals.dismiss');

// Vendor performance (read-only aggregates).
Route::get('vendor-performance', [VendorPerformanceController::class, 'index'])
    ->middleware('permission:vendor_performance:view')->name('vendor-performance.index');
Route::get('vendor-performance/{supplierAccountId}', [VendorPerformanceController::class, 'show'])
    ->middleware('permission:vendor_performance:view')->name('vendor-performance.show');
