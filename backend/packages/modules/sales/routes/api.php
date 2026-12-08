<?php

use Ibiz\Modules\Sales\Http\Controllers\PosClientController;
use Ibiz\Modules\Sales\Http\Controllers\PosSessionController;
use Ibiz\Modules\Sales\Http\Controllers\PosTerminalController;
use Ibiz\Modules\Sales\Http\Controllers\PosTerminalTypeController;
use Ibiz\Modules\Sales\Http\Controllers\SalesDocumentController;
use Ibiz\Modules\Sales\Http\Controllers\SalesDocumentTypeController;
use Ibiz\Modules\Sales\Http\Controllers\SalesHoldController;
use Ibiz\Modules\Sales\Http\Controllers\SalesPaymentController;
use Illuminate\Support\Facades\Route;

// Sales module routes.
// Registered by SalesServiceProvider under middleware:
//   throttle:tenant-api, initialize.tenancy.by.header, auth:api,
//   ensure.token.tenant.matches, resolve.tenant.scope, module.enabled:sales
// with prefix api/company/sales — so the full path is e.g.
// api/company/sales/sales-documents. The resolve.tenant.scope middleware
// activates the per-company database connection, so every company-scoped
// sales model queries the correct company database automatically.

// Sales document types (reference data).
Route::get('sales-document-types', [SalesDocumentTypeController::class, 'index'])
    ->middleware('permission:sales_document_type:view')->name('sales.document-types.index');
Route::get('sales-document-types/{id}', [SalesDocumentTypeController::class, 'show'])
    ->middleware('permission:sales_document_type:view')->name('sales.document-types.show');
Route::post('sales-document-types', [SalesDocumentTypeController::class, 'store'])
    ->middleware('permission:sales_document_type:create')->name('sales.document-types.store');
Route::put('sales-document-types/{id}', [SalesDocumentTypeController::class, 'update'])
    ->middleware('permission:sales_document_type:edit')->name('sales.document-types.update');
Route::delete('sales-document-types/{id}', [SalesDocumentTypeController::class, 'destroy'])
    ->middleware('permission:sales_document_type:delete')->name('sales.document-types.destroy');

// Sales documents (draft-only in phase 1).
Route::get('sales-documents', [SalesDocumentController::class, 'index'])
    ->middleware('permission:sales_document:view')->name('sales.documents.index');
Route::get('sales-documents/{id}', [SalesDocumentController::class, 'show'])
    ->middleware('permission:sales_document:view')->name('sales.documents.show');
Route::post('sales-documents', [SalesDocumentController::class, 'store'])
    ->middleware('permission:sales_document:create')->name('sales.documents.store');
Route::put('sales-documents/{id}', [SalesDocumentController::class, 'update'])
    ->middleware('permission:sales_document:edit')->name('sales.documents.update');
Route::delete('sales-documents/{id}', [SalesDocumentController::class, 'destroy'])
    ->middleware('permission:sales_document:delete')->name('sales.documents.destroy');
Route::get('sales-documents/{id}/next-number', [SalesDocumentController::class, 'nextNumber'])
    ->middleware('permission:sales_document:view')->name('sales.documents.next-number');

// Post / cancel pipeline + returns (phase 2).
Route::post('sales-documents/{id}/post', [SalesDocumentController::class, 'post'])
    ->middleware('permission:sales_document:post')->name('sales.documents.post');
Route::post('sales-documents/{id}/cancel', [SalesDocumentController::class, 'cancel'])
    ->middleware('permission:sales_document:cancel')->name('sales.documents.cancel');
Route::post('sales-documents/{id}/convert', [SalesDocumentController::class, 'convert'])
    ->middleware('permission:sales_document:create')->name('sales.documents.convert');
Route::get('sales-documents/{id}/returnable-lines', [SalesDocumentController::class, 'returnableLines'])
    ->middleware('permission:sales_document:view')->name('sales.documents.returnable-lines');
Route::post('sales-documents/{id}/return', [SalesDocumentController::class, 'returnDocument'])
    ->middleware(['permission:sales_document:create', 'permission:sales_document:post'])
    ->name('sales.documents.return');

// Sales payments / receipt collections (phase 3).
Route::get('sales-payments', [SalesPaymentController::class, 'index'])
    ->middleware('permission:sales_payment:view')->name('sales.payments.index');
Route::get('sales-payments/{id}', [SalesPaymentController::class, 'show'])
    ->middleware('permission:sales_payment:view')->name('sales.payments.show');
Route::post('sales-payments', [SalesPaymentController::class, 'store'])
    ->middleware('permission:sales_payment:create')->name('sales.payments.store');
Route::put('sales-payments/{id}', [SalesPaymentController::class, 'update'])
    ->middleware('permission:sales_payment:edit')->name('sales.payments.update');
Route::delete('sales-payments/{id}', [SalesPaymentController::class, 'destroy'])
    ->middleware('permission:sales_payment:delete')->name('sales.payments.destroy');
Route::post('sales-payments/{id}/post', [SalesPaymentController::class, 'post'])
    ->middleware('permission:sales_payment:post')->name('sales.payments.post');
Route::post('sales-payments/{id}/cancel', [SalesPaymentController::class, 'cancel'])
    ->middleware('permission:sales_payment:cancel')->name('sales.payments.cancel');

// POS terminal sessions (phase 4).
Route::get('pos/terminals', [PosTerminalController::class, 'index'])
    ->middleware('permission:sales_terminal:view')->name('sales.pos.terminals.index');

// Terminal type master data. Registered before `pos/terminals/{id}` so the
// literal segment is never swallowed by the parameterised route.
Route::get('pos/terminal-types', [PosTerminalTypeController::class, 'index'])
    ->middleware('permission:terminal_type:view')->name('sales.pos.terminal-types.index');
Route::post('pos/terminal-types', [PosTerminalTypeController::class, 'store'])
    ->middleware('permission:terminal_type:create')->name('sales.pos.terminal-types.store');
Route::get('pos/terminal-types/{id}', [PosTerminalTypeController::class, 'show'])
    ->middleware('permission:terminal_type:view')->name('sales.pos.terminal-types.show');
Route::put('pos/terminal-types/{id}', [PosTerminalTypeController::class, 'update'])
    ->middleware('permission:terminal_type:edit')->name('sales.pos.terminal-types.update');
Route::delete('pos/terminal-types/{id}', [PosTerminalTypeController::class, 'destroy'])
    ->middleware('permission:terminal_type:delete')->name('sales.pos.terminal-types.destroy');

// Terminal registration. A terminal is company-tier master data, so it carries
// no `company_id` — the active company database is implied by the connection.
Route::get('pos/terminals/{id}', [PosTerminalController::class, 'show'])
    ->middleware('permission:sales_terminal:view')->name('sales.pos.terminals.show');
Route::post('pos/terminals', [PosTerminalController::class, 'store'])
    ->middleware('permission:terminal:create')->name('sales.pos.terminals.store');
Route::put('pos/terminals/{id}', [PosTerminalController::class, 'update'])
    ->middleware('permission:terminal:edit')->name('sales.pos.terminals.update');
Route::delete('pos/terminals/{id}', [PosTerminalController::class, 'destroy'])
    ->middleware('permission:terminal:delete')->name('sales.pos.terminals.destroy');

// POS terminal client surface: heartbeat + print queue (D18).
Route::post('pos/terminals/{id}/heartbeat', [PosTerminalController::class, 'heartbeat'])
    ->whereNumber('id')
    ->middleware('permission:terminal_heartbeat:view')->name('sales.pos.terminals.heartbeat');
Route::post('pos/terminals/{id}/print-jobs', [PosTerminalController::class, 'queuePrint'])
    ->whereNumber('id')
    ->middleware('permission:terminal_print_job:create')->name('sales.pos.print-jobs.queue');
Route::get('pos/terminals/{id}/print-jobs', [PosTerminalController::class, 'printJobs'])
    ->whereNumber('id')
    ->middleware('permission:terminal_print_job:view')->name('sales.pos.print-jobs.poll');
Route::post('pos/print-jobs/{jobId}/complete', [PosTerminalController::class, 'completePrintJob'])
    ->whereNumber('jobId')
    ->middleware('permission:terminal_print_job:edit')->name('sales.pos.print-jobs.complete');
Route::post('pos/print-jobs/{jobId}/fail', [PosTerminalController::class, 'failPrintJob'])
    ->whereNumber('jobId')
    ->middleware('permission:terminal_print_job:edit')->name('sales.pos.print-jobs.fail');

// External POS client contract (D18): menu + receipt/print rendering.
Route::get('pos/menu', [PosClientController::class, 'menu'])
    ->middleware('permission:item:view')->name('sales.pos.menu');
Route::get('pos/capabilities', [PosClientController::class, 'capabilities'])
    ->middleware('permission:sales_terminal:view')->name('sales.pos.capabilities');
Route::post('pos/documents/{id}/print', [PosClientController::class, 'printDocument'])
    ->whereNumber('id')
    ->middleware('permission:terminal_print_job:create')->name('sales.pos.documents.print');

Route::get('pos/sessions', [PosSessionController::class, 'index'])
    ->middleware('permission:sales_terminal:view')->name('sales.pos.sessions.index');
Route::post('pos/sessions/open', [PosSessionController::class, 'open'])
    ->middleware('permission:sales_terminal:manage')->name('sales.pos.sessions.open');
Route::get('pos/sessions/{id}', [PosSessionController::class, 'show'])
    ->middleware('permission:sales_terminal:view')->name('sales.pos.sessions.show');
Route::post('pos/sessions/{id}/close', [PosSessionController::class, 'close'])
    ->middleware('permission:sales_terminal:manage')->name('sales.pos.sessions.close');
Route::post('pos/sessions/{id}/suspend', [PosSessionController::class, 'suspend'])
    ->middleware('permission:sales_terminal:manage')->name('sales.pos.sessions.suspend');
Route::post('pos/sessions/{id}/resume', [PosSessionController::class, 'resume'])
    ->middleware('permission:sales_terminal:manage')->name('sales.pos.sessions.resume');
Route::post('pos/sessions/{id}/sales', [PosSessionController::class, 'recordSale'])
    ->middleware(['permission:sales_document:create', 'permission:sales_terminal:manage'])
    ->name('sales.pos.sessions.sales');

// Z-Report: read-only reconciliation over a session's posted sales/payments
// (retail plan P6), produced at terminal-session close.
Route::get('pos/sessions/{id}/z-report', [PosSessionController::class, 'zReport'])
    ->whereNumber('id')
    ->middleware('permission:sales_terminal:view')->name('sales.pos.sessions.z-report');

// Held / suspended / layaway carts (retail plan P1).
Route::get('sales-holds', [SalesHoldController::class, 'index'])
    ->middleware('permission:sales_document:view')->name('sales.holds.index');
Route::get('sales-holds/{id}', [SalesHoldController::class, 'show'])
    ->whereNumber('id')
    ->middleware('permission:sales_document:view')->name('sales.holds.show');
Route::post('sales-holds', [SalesHoldController::class, 'store'])
    ->middleware('permission:sales_document:create')->name('sales.holds.store');
Route::post('sales-holds/{id}/resume', [SalesHoldController::class, 'resume'])
    ->whereNumber('id')
    ->middleware('permission:sales_document:create')->name('sales.holds.resume');
Route::post('sales-holds/{id}/convert', [SalesHoldController::class, 'convert'])
    ->whereNumber('id')
    ->middleware('permission:sales_document:create')->name('sales.holds.convert');
Route::post('sales-holds/{id}/cancel', [SalesHoldController::class, 'cancel'])
    ->whereNumber('id')
    ->middleware('permission:sales_document:cancel')->name('sales.holds.cancel');
