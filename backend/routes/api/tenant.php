<?php

use App\Http\Controllers\AppModuleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\OsPersonalizationController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\Tenant\Accounting\AccountController;
use App\Http\Controllers\Tenant\Accounting\AccountGroupController;
use App\Http\Controllers\Tenant\Accounting\BankAccountController;
use App\Http\Controllers\Tenant\BranchAssignmentController;
use App\Http\Controllers\Tenant\Company\BranchController;
use App\Http\Controllers\Tenant\Company\CompanyContextController;
use App\Http\Controllers\Tenant\Company\CompanyController;
use App\Http\Controllers\Tenant\Company\CompanyUserController;
use App\Http\Controllers\Tenant\Company\FiscalYearController;
use App\Http\Controllers\Tenant\Company\TaxSettingController;
use App\Http\Controllers\Tenant\CompanyAccessController;
use App\Http\Controllers\Tenant\GroupReportController;
use App\Http\Controllers\Tenant\Ird\IrdBillController;
use App\Http\Controllers\Tenant\ManagementUserController;
use App\Http\Controllers\Tenant\PermissionRegistryController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TwoFactorController;
use Ibiz\Modules\Masters\Http\Controllers\CurrencyController;
use Ibiz\Modules\Masters\Http\Controllers\CurrencySettingController;
use Ibiz\Modules\Masters\Http\Controllers\DocumentNumberSequenceController;
use Illuminate\Support\Facades\Route;

// Protected tenant routes (Unscoped)
Route::middleware([
    'throttle:tenant-api',
    'initialize.tenancy.by.header',
    'auth:api',
    'ensure.token.tenant.matches',
    'check.package',
    'resolve.tenant.scope',
])->group(function () {
    Route::prefix('tenant/auth')->middleware('ensure.session.current')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/refresh', [AuthController::class, 'refresh']);
        Route::post('/verify-password', [AuthController::class, 'verifyPassword']);
        Route::get('/sessions', [AuthController::class, 'sessions']);
        Route::post('/sessions/{sessionId}/revoke', [AuthController::class, 'revokeSession']);
        Route::post('/2fa/enable', [TwoFactorController::class, 'sendCode']);
        Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm']);
        Route::post('/2fa/disable', [TwoFactorController::class, 'disable']);
    });

    // Package information for current tenant
    Route::get('/tenant/package', [PackageController::class, 'current']);
    Route::get('/tenant/profile', [TenantController::class, 'profile']);

    // App module manifest — the OS shell's source of truth for installed apps
    Route::get('/tenant/app-modules/manifest', [AppModuleController::class, 'manifest']);
    Route::get('/tenant/app-modules', [AppModuleController::class, 'index']);

    // Company entry / switching (management users)
    Route::prefix('tenant/companies')->middleware('reject.employee')->group(function () {
        Route::get('/assigned', [CompanyAccessController::class, 'assigned']);
        Route::post('/{companyId}/activate', [CompanyAccessController::class, 'activate']);
    });

    // Company context — active modules + industry vocabulary for the current
    // company (category-driven content composition, Phase 2.9).
    Route::get('/tenant/company/context', CompanyContextController::class);

    // Company management
    Route::prefix('tenant/companies')->middleware(['reject.employee', 'permission:company:view'])->group(function () {
        Route::get('/', [CompanyController::class, 'index']);
        Route::get('/categories', [CompanyController::class, 'categories']);
        Route::post('/', [CompanyController::class, 'store'])->middleware('permission:company:create');
        Route::get('/{company}', [CompanyController::class, 'show']);
        Route::put('/{company}', [CompanyController::class, 'update'])->middleware('permission:company:edit');
        Route::delete('/{company}', [CompanyController::class, 'destroy'])->middleware('permission:company:delete');
        Route::get('/{company}/checklist', [CompanyController::class, 'checklist']);
        Route::put('/{company}/checklist', [CompanyController::class, 'updateChecklist'])->middleware('permission:company:edit');
        Route::post('/{company}/checklist/bulk', [CompanyController::class, 'bulkUpdateChecklist'])->middleware('permission:company:edit');
        Route::get('/{company}/database/check', [CompanyController::class, 'checkDatabase']);
        Route::post('/{company}/database/provision', [CompanyController::class, 'provisionDatabase'])->middleware('permission:company:edit');
        Route::get('/{company}/summary', [CompanyController::class, 'summary']);
        Route::get('/{company}/accounts', [CompanyController::class, 'accounts']);
        Route::get('/{company}/domains', [CompanyController::class, 'domains']);
        Route::post('/{company}/domains', [CompanyController::class, 'addDomain'])->middleware('permission:company:edit');
        Route::delete('/{company}/domains/{domainId}', [CompanyController::class, 'removeDomain'])
            ->middleware('permission:company:edit')
            ->where('domainId', '[0-9]+');
        Route::post('/{companyId}/users', [CompanyUserController::class, 'store'])->middleware('permission:users:create');
        Route::get('/{companyId}/users', [CompanyUserController::class, 'index'])->middleware('permission:users:view');
        Route::put('/{companyId}/users/{userId}', [CompanyUserController::class, 'update'])->middleware('permission:users:edit');
        Route::put('/{companyId}/branch-assignments/{userId}', [BranchAssignmentController::class, 'syncForCompany'])
            ->middleware('permission:users:edit')
            ->whereNumber('userId');
        // Per-company module activation (Phase 5) — company settings UI
        Route::get('/{companyId}/modules', [AppModuleController::class, 'companyModules'])
            ->whereNumber('companyId');
        Route::post('/{companyId}/modules/{appModule}/toggle', [AppModuleController::class, 'toggleCompanyModule'])
            ->whereNumber('companyId')
            ->middleware('permission:company:edit');
    });

    // Branch management
    Route::prefix('tenant/branches')->middleware('permission:branch:view')->group(function () {
        Route::get('/', [BranchController::class, 'index']);
        Route::post('/', [BranchController::class, 'store'])->middleware('permission:branch:create');
        Route::get('/{branch}', [BranchController::class, 'show']);
        Route::put('/{branch}', [BranchController::class, 'update'])->middleware('permission:branch:edit');
        Route::delete('/{branch}', [BranchController::class, 'destroy'])->middleware('permission:branch:delete');
    });

    // Fiscal Year management
    Route::prefix('tenant/fiscal-years')->middleware('permission:fiscal_year:view')->group(function () {
        Route::get('/', [FiscalYearController::class, 'index']);
        Route::post('/', [FiscalYearController::class, 'store'])->middleware('permission:fiscal_year:create');
        Route::get('/{fiscalYear}', [FiscalYearController::class, 'show']);
        Route::put('/{fiscalYear}', [FiscalYearController::class, 'update'])->middleware('permission:fiscal_year:edit');
        Route::delete('/{fiscalYear}', [FiscalYearController::class, 'destroy'])->middleware('permission:fiscal_year:delete');
    });

    // Tax Settings
    Route::prefix('tenant/tax-settings')->middleware('permission:tax_setting:view')->group(function () {
        Route::get('/', [TaxSettingController::class, 'index']);
        Route::post('/', [TaxSettingController::class, 'store'])->middleware('permission:tax_setting:edit');
        Route::get('/{taxSetting}', [TaxSettingController::class, 'show']);
        Route::put('/{taxSetting}', [TaxSettingController::class, 'update'])->middleware('permission:tax_setting:edit');
        Route::delete('/{taxSetting}', [TaxSettingController::class, 'destroy'])->middleware('permission:tax_setting:edit');
        Route::get('/company/{companyId}', [TaxSettingController::class, 'showForCompany']);
        Route::post('/company/{companyId}', [TaxSettingController::class, 'storeForCompany'])->middleware('permission:tax_setting:edit');
    });

    // Currency Settings
    Route::prefix('tenant/currency-settings')->middleware('permission:company:view')->group(function () {
        Route::get('/company/{companyId}', [CurrencySettingController::class, 'show']);
        Route::post('/company/{companyId}', [CurrencySettingController::class, 'upsert'])->middleware('permission:company:edit');
    });

    // Currency master list (CRUD)
    Route::prefix('tenant/currencies')->middleware('permission:currency:view')->group(function () {
        Route::get('/', [CurrencyController::class, 'index']);
        Route::post('/', [CurrencyController::class, 'store'])->middleware('permission:currency:create');
        Route::put('/{currency}', [CurrencyController::class, 'update'])->middleware('permission:currency:edit');
        Route::post('/{currencyId}/toggle-status', [CurrencyController::class, 'changeStatus'])->middleware('permission:currency:edit');
    });

    // Canonical permission registry (for the permission management UI)
    Route::get('/tenant/permissions/registry', [PermissionRegistryController::class, 'index'])
        ->middleware('permission:permissions:view');

    // Management Users + their per-company assignments. Gated by the registry
    // `users:*` permissions (Super Admin holds all; Admin holds all but delete).
    Route::prefix('tenant/users')->middleware('reject.employee')->group(function () {
        Route::get('/', [ManagementUserController::class, 'index'])->middleware('permission:users:view');
        Route::post('/', [ManagementUserController::class, 'store'])->middleware('permission:users:create');
        // Options must be registered BEFORE /{user} so "options" is not treated
        // as a user id by implicit binding.
        Route::get('/options', [ManagementUserController::class, 'options'])->middleware('permission:users:view');
        Route::get('/{user}', [ManagementUserController::class, 'show'])->middleware('permission:users:view');
        Route::put('/{user}', [ManagementUserController::class, 'update'])->middleware('permission:users:edit');
        Route::delete('/{user}', [ManagementUserController::class, 'destroy'])->middleware('permission:users:delete');
        Route::post('/{user}/assignments', [ManagementUserController::class, 'assignCompany'])->middleware('permission:users:edit');
        Route::put('/{user}/assignments/{companyId}', [ManagementUserController::class, 'updateAssignment'])->middleware('permission:users:edit');
        Route::delete('/{user}/assignments/{companyId}', [ManagementUserController::class, 'revokeAssignment'])->middleware('permission:users:edit');
    });

    // Employee branch assignments (company side). Admin-only: this endpoint
    // rewrites who may operate in which branches, so it is gated like user
    // management. resolve.tenant.scope activates the company connection.
    // NOTE: writing goes through the company-scoped
    // PUT /tenant/companies/{companyId}/branch-assignments/{userId} so the
    // managed company is explicit (may differ from the active context).
    Route::prefix('tenant/branch-assignments')->middleware(['reject.employee', 'resolve.tenant.scope', 'permission:users:edit'])->group(function () {
        Route::get('/', [BranchAssignmentController::class, 'index']);
    });

    // Document Number Sequences
    Route::prefix('tenant/document-number-sequences')->group(function () {
        // Catalog of numberable types registered by installed modules.
        // Declared before /{documentNumberSequence} so "types" is not captured
        // as an id.
        Route::get('/types', [DocumentNumberSequenceController::class, 'types']);
        Route::get('/', [DocumentNumberSequenceController::class, 'index']);
        Route::post('/', [DocumentNumberSequenceController::class, 'store']);
        Route::get('/{documentNumberSequence}/ledger', [DocumentNumberSequenceController::class, 'ledger']);
        Route::get('/{documentNumberSequence}', [DocumentNumberSequenceController::class, 'show']);
        Route::put('/{documentNumberSequence}', [DocumentNumberSequenceController::class, 'update']);
        Route::delete('/{documentNumberSequence}', [DocumentNumberSequenceController::class, 'destroy']);
    });

    // Accounting: Account Groups (tenant-shared chart of accounts)
    Route::prefix('tenant/account-groups')->group(function () {
        Route::get('/', [AccountGroupController::class, 'index'])->middleware('permission:account_group:view');
        Route::post('/', [AccountGroupController::class, 'store'])->middleware('permission:account_group:create');
        Route::get('/{accountGroup}', [AccountGroupController::class, 'show'])->middleware('permission:account_group:view');
        Route::put('/{accountGroup}', [AccountGroupController::class, 'update'])->middleware('permission:account_group:edit');
        Route::delete('/{accountGroup}', [AccountGroupController::class, 'destroy'])->middleware('permission:account_group:delete');
    });

    // Accounting: Accounts / Ledgers (tenant-shared chart of accounts)
    Route::prefix('tenant/accounts')->group(function () {
        Route::get('/', [AccountController::class, 'index'])->middleware('permission:account:view');
        Route::post('/', [AccountController::class, 'store'])->middleware('permission:account:create');
        Route::get('/{account}/transactions', [AccountController::class, 'transactions'])->middleware('permission:account:view');
        Route::get('/{account}/bank-accounts', [BankAccountController::class, 'index'])->middleware('permission:account:view');
        Route::post('/{account}/bank-accounts', [BankAccountController::class, 'store'])->middleware('permission:account:edit');
        Route::put('/{account}/bank-accounts/{bankAccount}', [BankAccountController::class, 'update'])->middleware('permission:account:edit');
        Route::get('/{account}', [AccountController::class, 'show'])->middleware('permission:account:view');
        Route::put('/{account}', [AccountController::class, 'update'])->middleware('permission:account:edit');
        Route::delete('/{account}', [AccountController::class, 'destroy'])->middleware('permission:account:delete');
    });

    Route::prefix('os')->group(function () {
        Route::get('personalization', [OsPersonalizationController::class, 'show']);
        Route::put('personalization', [OsPersonalizationController::class, 'update']);
        Route::delete('personalization/reset', [OsPersonalizationController::class, 'reset']);
    });

    // Group consolidated reports (Owner Console). Tenant-scope: no company
    // context required or honored — the service fans out over every active
    // company itself. Strictly for tenant owners (can_manage_all_companies).
    Route::prefix('tenant/group')->middleware('group.reports.owner')->group(function () {
        Route::get('kpis', [GroupReportController::class, 'kpis']);
        Route::get('trial-balance', [GroupReportController::class, 'trialBalance']);
        Route::get('profit-loss', [GroupReportController::class, 'profitLoss']);
        Route::get('balance-sheet', [GroupReportController::class, 'balanceSheet']);
    });

    // IRD PAN validation
    Route::post('ird/pan-search', [TenantController::class, 'searchPan']);

    // IRD register + CBMS (Nepal e-billing) — see v2-ird-design.md §4.
    Route::prefix('tenant/ird')->middleware(['reject.employee', 'permission:ird:view'])->group(function () {
        Route::get('bills', [IrdBillController::class, 'index']);
        Route::get('summary', [IrdBillController::class, 'summary']);
        Route::get('fiscal-years', [IrdBillController::class, 'fiscalYears']);
        Route::post('refresh', [IrdBillController::class, 'refresh'])
            ->middleware(['permission:ird:refresh', 'throttle:2,1']);
        Route::get('bills/{billNo}', [IrdBillController::class, 'show'])->where('billNo', '.*');
    });
});
