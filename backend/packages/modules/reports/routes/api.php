<?php

// Reports module routes — registered under module.enabled:reports middleware.
// The module prefix (api/company/reports) is applied by ModuleServiceProvider.

use Ibiz\Modules\Reports\Http\Controllers\ReportRenderController;
use Ibiz\Modules\Reports\Http\Controllers\ReportTreeController;
use Illuminate\Support\Facades\Route;

Route::get('tree', [ReportTreeController::class, 'tree'])
    ->name('reports.tree')
    ->middleware('permission:reports:view');

Route::get('dashboard', [ReportTreeController::class, 'dashboard'])
    ->name('reports.dashboard')
    ->middleware('permission:reports:view');

Route::get('trial-balance', [ReportTreeController::class, 'trialBalance'])
    ->name('reports.trial-balance')
    ->middleware('permission:reports:view');

Route::get('ledger', [ReportTreeController::class, 'ledger'])
    ->name('reports.ledger')
    ->middleware('permission:reports:view');

Route::get('day-book', [ReportTreeController::class, 'dayBook'])
    ->name('reports.day-book')
    ->middleware('permission:reports:view');

Route::get('cash-book', [ReportTreeController::class, 'cashBook'])
    ->name('reports.cash-book')
    ->middleware('permission:reports:view');

Route::get('profit-loss', [ReportTreeController::class, 'profitLoss'])
    ->name('reports.profit-loss')
    ->middleware('permission:reports:view');

Route::get('balance-sheet', [ReportTreeController::class, 'balanceSheet'])
    ->name('reports.balance-sheet')
    ->middleware('permission:reports:view');

Route::get('vat-summary', [ReportTreeController::class, 'vatSummary'])
    ->name('reports.vat-summary')
    ->middleware('permission:reports:view');

Route::get('stock-summary', [ReportTreeController::class, 'stockSummary'])
    ->name('reports.stock-summary')
    ->middleware('permission:reports:view');

Route::get('stock-ledger', [ReportTreeController::class, 'stockLedger'])
    ->name('reports.stock-ledger')
    ->middleware('permission:reports:view');

Route::get('low-stock', [ReportTreeController::class, 'lowStock'])
    ->name('reports.low-stock')
    ->middleware('permission:reports:view');

Route::get('stock-valuation', [ReportTreeController::class, 'stockValuation'])
    ->name('reports.stock-valuation')
    ->middleware('permission:reports:view');

Route::get('batch-expiry', [ReportTreeController::class, 'batchExpiry'])
    ->name('reports.batch-expiry')
    ->middleware('permission:reports:view');

Route::get('sales-register', [ReportTreeController::class, 'salesRegister'])
    ->name('reports.sales-register')
    ->middleware('permission:reports:view');

// IRD statutory registers (Nepal) — see v2-ird-design.md §8.
Route::get('annexure-13', [ReportTreeController::class, 'annexure13'])
    ->name('reports.annexure-13')
    ->middleware('permission:reports:view');

Route::get('maskewari', [ReportTreeController::class, 'maskewari'])
    ->name('reports.maskewari')
    ->middleware('permission:reports:view');

Route::get('one-lakh-above', [ReportTreeController::class, 'oneLakhAbove'])
    ->name('reports.one-lakh-above')
    ->middleware('permission:reports:view');

Route::get('tds-register', [ReportTreeController::class, 'tdsRegister'])
    ->name('reports.tds-register')
    ->middleware('permission:reports:view');

// Analytics (S7): cash flow, inventory turnover/deadstock, demand forecasting.
Route::get('cash-flow', [ReportTreeController::class, 'cashFlow'])
    ->name('reports.cash-flow')
    ->middleware('permission:reports:view');

Route::get('inventory-turnover', [ReportTreeController::class, 'inventoryTurnover'])
    ->name('reports.inventory-turnover')
    ->middleware('permission:reports:view');

Route::get('demand-forecast', [ReportTreeController::class, 'demandForecast'])
    ->name('reports.demand-forecast')
    ->middleware('permission:reports:view');

Route::get('{key}/render', [ReportRenderController::class, 'render'])
    ->name('reports.render')
    ->middleware(['permission:reports:view', 'throttle:report-render']);
