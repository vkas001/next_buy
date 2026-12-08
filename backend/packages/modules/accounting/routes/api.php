<?php

use Ibiz\Modules\Accounting\Http\Controllers\BankReconciliationController;
use Ibiz\Modules\Accounting\Http\Controllers\VoucherController;
use Ibiz\Modules\Accounting\Http\Controllers\VoucherTypeController;
use Illuminate\Support\Facades\Route;

// Accounting module API — registered by AccountingServiceProvider under
// middleware initialize.tenancy.by.header, auth:api, ensure.token.tenant.matches,
// resolve.tenant.scope, module.enabled:accounting with prefix api/company/accounting.
// Voucher types are owned by accounting (seeded first for every company);
// canonical seeded codes are protected against rename/delete by the controller.

Route::get('voucher-types', [VoucherTypeController::class, 'index'])
    ->name('voucher-types.index')
    ->middleware('permission:voucher_type:view');
Route::get('voucher-types/{id}', [VoucherTypeController::class, 'show'])
    ->name('voucher-types.show')
    ->middleware('permission:voucher_type:view');
Route::post('voucher-types', [VoucherTypeController::class, 'store'])
    ->name('voucher-types.store')
    ->middleware('permission:voucher_type:create');
Route::put('voucher-types/{id}', [VoucherTypeController::class, 'update'])
    ->name('voucher-types.update')
    ->middleware('permission:voucher_type:edit');
Route::delete('voucher-types/{id}', [VoucherTypeController::class, 'destroy'])
    ->name('voucher-types.destroy')
    ->middleware('permission:voucher_type:delete');

// Vouchers (journal entries) — list + balanced manual entry.
Route::get('vouchers', [VoucherController::class, 'index'])
    ->name('vouchers.index')
    ->middleware('permission:voucher:view');
Route::get('vouchers/{id}', [VoucherController::class, 'show'])
    ->name('vouchers.show')
    ->middleware('permission:voucher:view');
Route::post('vouchers', [VoucherController::class, 'store'])
    ->name('vouchers.store')
    ->middleware('permission:voucher:create');

// Bank reconciliation (S9) — read-only matching of imported statement lines
// against the cash/bank ledger; no journal writes.
Route::get('bank-reconciliations', [BankReconciliationController::class, 'index'])
    ->name('bank-reconciliations.index')
    ->middleware('permission:bank_reconciliation:view');
Route::post('bank-reconciliations', [BankReconciliationController::class, 'store'])
    ->name('bank-reconciliations.store')
    ->middleware('permission:bank_reconciliation:create');
Route::get('bank-reconciliations/{id}', [BankReconciliationController::class, 'show'])
    ->whereNumber('id')
    ->name('bank-reconciliations.show')
    ->middleware('permission:bank_reconciliation:view');
Route::get('bank-reconciliations/{id}/statement', [BankReconciliationController::class, 'statement'])
    ->whereNumber('id')
    ->name('bank-reconciliations.statement')
    ->middleware('permission:bank_reconciliation:view');
Route::post('bank-reconciliations/{id}/import', [BankReconciliationController::class, 'import'])
    ->whereNumber('id')
    ->name('bank-reconciliations.import')
    ->middleware('permission:bank_reconciliation:create');
Route::post('bank-reconciliations/{id}/auto-match', [BankReconciliationController::class, 'autoMatch'])
    ->whereNumber('id')
    ->name('bank-reconciliations.auto-match')
    ->middleware('permission:bank_reconciliation:match');
Route::post('bank-reconciliations/{id}/lines/{lineId}/match', [BankReconciliationController::class, 'match'])
    ->whereNumber('id')->whereNumber('lineId')
    ->name('bank-reconciliations.lines.match')
    ->middleware('permission:bank_reconciliation:match');
Route::post('bank-reconciliations/{id}/lines/{lineId}/unmatch', [BankReconciliationController::class, 'unmatch'])
    ->whereNumber('id')->whereNumber('lineId')
    ->name('bank-reconciliations.lines.unmatch')
    ->middleware('permission:bank_reconciliation:match');
Route::post('bank-reconciliations/{id}/complete', [BankReconciliationController::class, 'complete'])
    ->whereNumber('id')
    ->name('bank-reconciliations.complete')
    ->middleware('permission:bank_reconciliation:match');
